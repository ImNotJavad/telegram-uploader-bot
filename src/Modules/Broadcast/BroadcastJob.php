<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Broadcast;

use Uploderbot\Core\App;
use Uploderbot\Core\JobQueue;
use Uploderbot\Modules\Broadcast\BroadcastView;

/**
 * کار ارسال همگانی — ارسال هم‌زمان با curl_multi (callBatch) و بازیابی کامل 429
 */
final class BroadcastJob
{
    /** @param array<string, mixed> $job @param array<string, mixed> $payload */
    public static function handle(App $app, JobQueue $queue, array $job, array $payload): string
    {
        $mode      = (string)($payload['mode'] ?? 'copy');
        $fromChat  = (int)($payload['from_chat'] ?? 0);
        $messageId = (int)($payload['message_id'] ?? 0);
        $useKeyset = array_key_exists('last_id', $payload);
        $lastId    = (int)($payload['last_id'] ?? 0);
        $offset    = (int)($payload['offset'] ?? 0);
        $ok        = (int)($payload['ok'] ?? 0);
        $fail      = (int)($payload['fail'] ?? 0);
        $blocked   = (int)($payload['blocked'] ?? 0);
        $targetOnly = !empty($payload['target_only']);
        $retryIds  = array_values(array_filter(
            array_map('intval', (array)($payload['retry_ids'] ?? [])),
            static fn (int $id): bool => $id > 0
        ));

        $batch      = max(1, (int)$app->config()->get('send_batch', 200));
        $chunkSize  = max(1, min(25, (int)$app->config()->get('broadcast_chunk', 10)));
        $timeBudget = max(0.0, (float)$app->config()->get('broadcast_budget', 20.0));
        $startedAt  = microtime(true);
        $total      = isset($payload['total']) ? (int)$payload['total'] : $app->users()->countAll();
        $jobId      = (int)$job['id'];
        $apiMethod  = $mode === 'copy' ? 'copyMessage' : 'forwardMessage';

        if ($retryIds !== []) {
            $retryOutcome = self::sendChunks(
                $app,
                $queue,
                $jobId,
                $apiMethod,
                $fromChat,
                $messageId,
                $retryIds,
                $chunkSize,
                $timeBudget,
                $startedAt,
                $lastId,
                $offset,
                $ok,
                $fail,
                $blocked,
                $mode,
                false,
                $targetOnly,
                $total
            );
            if ($retryOutcome['cancelled']) {
                return JobQueue::RESULT_DONE;
            }
            $ok = $retryOutcome['ok'];
            $fail = $retryOutcome['fail'];
            $blocked = $retryOutcome['blocked'];
            if ($retryOutcome['reschedule']) {
                return JobQueue::RESULT_RESCHEDULE;
            }
            if ($targetOnly) {
                $fresh = $queue->find($jobId);
                if ($fresh !== null && $fresh['status'] === JobQueue::STATUS_PENDING) {
                    self::finish($app, $queue, $jobId, $mode, $total, $ok, $fail, $blocked, true);
                }
                return JobQueue::RESULT_DONE;
            }
        } elseif ($targetOnly) {
            self::finish($app, $queue, $jobId, $mode, $total, $ok, $fail, $blocked, true);
            return JobQueue::RESULT_DONE;
        }

        $users = $useKeyset
            ? $app->users()->pageAfter($lastId, $batch)
            : $app->users()->page($offset, $batch);

        if ($users === []) {
            $fresh = $queue->find($jobId);
            if ($fresh !== null && $fresh['status'] === JobQueue::STATUS_PENDING) {
                self::finish($app, $queue, $jobId, $mode, $total, $ok, $fail, $blocked);
            }
            return JobQueue::RESULT_DONE;
        }

        $userIds = array_map(static fn (array $u): int => (int)$u['user_id'], $users);

        $outcome = self::sendChunks(
            $app,
            $queue,
            $jobId,
            $apiMethod,
            $fromChat,
            $messageId,
            $userIds,
            $chunkSize,
            $timeBudget,
            $startedAt,
            $lastId,
            $offset,
            $ok,
            $fail,
            $blocked,
            $mode,
            true
        );

        if ($outcome['cancelled']) {
            return JobQueue::RESULT_DONE;
        }
        if ($outcome['reschedule']) {
            return JobQueue::RESULT_RESCHEDULE;
        }

        $fresh = $queue->find($jobId);
        if ($fresh === null || $fresh['status'] !== JobQueue::STATUS_PENDING) {
            return JobQueue::RESULT_DONE;
        }

        $lastProcessedId = $outcome['last_id'];
        $hasMore = count($users) === $batch && $app->users()->pageAfter($lastProcessedId, 1) !== [];
        if (!$hasMore) {
            self::finish($app, $queue, $jobId, $mode, $total, $outcome['ok'], $outcome['fail'], $outcome['blocked']);
            return JobQueue::RESULT_DONE;
        }

        $queue->update($jobId, [
            'mode'       => $mode,
            'from_chat'  => $fromChat,
            'message_id' => $messageId,
            'last_id'    => $lastProcessedId,
            'offset'     => $outcome['offset'],
            'ok'         => $outcome['ok'],
            'fail'       => $outcome['fail'],
            'blocked'    => $outcome['blocked'],
        ], time() + 50);
        gc_collect_cycles();
        return JobQueue::RESULT_RESCHEDULE;
    }

    /**
     * @param array<int, int> $userIds
     * @return array{cancelled: bool, reschedule: bool, last_id: int, offset: int, ok: int, fail: int, blocked: int}
     */
    private static function sendChunks(
        App $app,
        JobQueue $queue,
        int $jobId,
        string $apiMethod,
        int $fromChat,
        int $messageId,
        array $userIds,
        int $chunkSize,
        float $timeBudget,
        float $startedAt,
        int $lastId,
        int $offset,
        int $ok,
        int $fail,
        int $blocked,
        string $mode,
        bool $advanceCursor = false,
        bool $targetOnly = false,
        int $totalOverride = 0,
    ): array {
        $chunks = array_chunk($userIds, $chunkSize);
        $lastProcessedId = $lastId;
        $processedOffset = $offset;
        $chunksDone = 0;

        foreach ($chunks as $chunkIdx => $chunk) {
            if ($chunkIdx > 0) {
                if ($chunksDone % 3 === 0) {
                    $fresh = $queue->find($jobId);
                    if ($fresh === null || $fresh['status'] !== JobQueue::STATUS_PENDING) {
                        return ['cancelled' => true, 'reschedule' => false, 'last_id' => $lastProcessedId, 'offset' => $processedOffset, 'ok' => $ok, 'fail' => $fail, 'blocked' => $blocked];
                    }
                    $cpPayload = [
                        'mode'       => $mode,
                        'from_chat'  => $fromChat,
                        'message_id' => $messageId,
                        'last_id'    => $lastProcessedId,
                        'offset'     => $processedOffset,
                        'ok'         => $ok,
                        'fail'       => $fail,
                        'blocked'    => $blocked,
                    ];
                    if (!$advanceCursor) {
                        $cpPayload['retry_ids'] = array_merge(...array_slice($chunks, $chunkIdx));
                        if ($targetOnly) {
                            $cpPayload['target_only'] = true;
                            $cpPayload['total'] = $totalOverride;
                        }
                    }
                    $queue->update($jobId, $cpPayload);
                }

                if ($timeBudget > 0 && (microtime(true) - $startedAt) >= $timeBudget) {
                    $fresh = $queue->find($jobId);
                    if ($fresh === null || $fresh['status'] !== JobQueue::STATUS_PENDING) {
                        return ['cancelled' => true, 'reschedule' => false, 'last_id' => $lastProcessedId, 'offset' => $processedOffset, 'ok' => $ok, 'fail' => $fail, 'blocked' => $blocked];
                    }
                    $newPayload = [
                        'mode'       => $mode,
                        'from_chat'  => $fromChat,
                        'message_id' => $messageId,
                        'last_id'    => $lastProcessedId,
                        'offset'     => $processedOffset,
                        'ok'         => $ok,
                        'fail'       => $fail,
                        'blocked'    => $blocked,
                    ];
                    if (!$advanceCursor) {
                        $newPayload['retry_ids'] = array_merge(...array_slice($chunks, $chunkIdx));
                        if ($targetOnly) {
                            $newPayload['target_only'] = true;
                            $newPayload['total'] = $totalOverride;
                        }
                    }
                    $queue->update($jobId, $newPayload, time());
                    return ['cancelled' => false, 'reschedule' => true, 'last_id' => $lastProcessedId, 'offset' => $processedOffset, 'ok' => $ok, 'fail' => $fail, 'blocked' => $blocked];
                }
            }

            $requests = [];
            foreach ($chunk as $uid) {
                if ($uid === $fromChat) {
                    $ok++;
                    if ($advanceCursor) {
                        $processedOffset++;
                        $lastProcessedId = $uid;
                    }
                    continue;
                }
                $requests[$uid] = [
                    'method' => $apiMethod,
                    'params' => [
                        'chat_id'      => $uid,
                        'from_chat_id' => $fromChat,
                        'message_id'   => $messageId,
                    ],
                ];
                if ($advanceCursor) {
                    $processedOffset++;
                    $lastProcessedId = $uid;
                }
            }

            $responses = $app->api()->callBatch($requests, $chunkSize);
            $retryLater = [];
            $blockedIds = [];
            $maxRetryAfter = 0;

            foreach ($responses as $uid => $res) {
                if ($res && !empty($res->ok)) {
                    $ok++;
                    continue;
                }
                if ($res !== null && (int)($res->error_code ?? 0) === 429) {
                    $retryLater[] = (int)$uid;
                    $maxRetryAfter = max($maxRetryAfter, min(300, (int)($res->parameters->retry_after ?? 15)));
                    continue;
                }
                $fail++;
                if ($res !== null && (int)($res->error_code ?? 0) === 403) {
                    $blocked++;
                    $blockedIds[] = (int)$uid;
                }
            }
            if ($blockedIds !== []) {
                $app->users()->markBlocked($blockedIds);
            }

            if ($retryLater !== []) {
                $fresh = $queue->find($jobId);
                if ($fresh === null || $fresh['status'] !== JobQueue::STATUS_PENDING) {
                    return ['cancelled' => true, 'reschedule' => false, 'last_id' => $lastProcessedId, 'offset' => $processedOffset, 'ok' => $ok, 'fail' => $fail, 'blocked' => $blocked];
                }
                if (!$advanceCursor && isset($chunks[$chunkIdx + 1])) {
                    $retryLater = array_merge($retryLater, ...array_slice($chunks, $chunkIdx + 1));
                }
                $retryPayload = [
                    'mode'       => $mode,
                    'from_chat'  => $fromChat,
                    'message_id' => $messageId,
                    'last_id'    => $lastProcessedId,
                    'offset'     => $processedOffset,
                    'ok'         => $ok,
                    'fail'       => $fail,
                    'blocked'    => $blocked,
                    'retry_ids'  => $retryLater,
                ];
                if ($targetOnly) {
                    $retryPayload['target_only'] = true;
                    $retryPayload['total'] = $totalOverride;
                }
                $queue->update($jobId, $retryPayload, time() + max(5, $maxRetryAfter));
                return ['cancelled' => false, 'reschedule' => true, 'last_id' => $lastProcessedId, 'offset' => $processedOffset, 'ok' => $ok, 'fail' => $fail, 'blocked' => $blocked];
            }

            $chunksDone++;
        }

        return ['cancelled' => false, 'reschedule' => false, 'last_id' => $lastProcessedId, 'offset' => $processedOffset, 'ok' => $ok, 'fail' => $fail, 'blocked' => $blocked];
    }

    private static function finish(App $app, JobQueue $queue, int $jobId, string $mode, int $total, int $ok, int $fail, int $blocked = 0, bool $targetOnly = false): void
    {
        $queue->complete($jobId);
        if (!$targetOnly) {
            $app->settings()->set(['blocked' => $blocked]);
        }
        $app->notifyAdminsLocalized(static fn (string $lang): array => [
            'text' => BroadcastView::broadcastReport($mode, $total, $ok, $fail, $lang),
        ]);
        $app->plugins()->fire('broadcast.completed', ['app' => $app, 'total' => $total, 'ok' => $ok, 'fail' => $fail]);
    }
}
