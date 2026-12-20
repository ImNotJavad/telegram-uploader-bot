<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Broadcast;

use Uploderbot\Core\Config;
use Uploderbot\Core\JobQueue;
use Uploderbot\Modules\Admin\AdminRepository;
use Uploderbot\Modules\User\UserRepository;

/**
 * سرویس صف ارسال همگانی
 */
final class BroadcastService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AdminRepository $admins,
        private readonly JobQueue $jobs,
        private readonly Config $config,
    ) {}

    public function isRunning(): bool
    {
        return $this->jobs->isRunning(JobQueue::TYPE_BROADCAST);
    }

    /** @return array{total: int, minutes: int, batch: int} */
    public function enqueue(string $mode, int $fromChat, int $messageId): array
    {
        $total = $this->users->countAll();
        $this->jobs->enqueue(JobQueue::TYPE_BROADCAST, [
            'mode'       => $mode,
            'from_chat'  => $fromChat,
            'message_id' => $messageId,
            'last_id'    => 0,
            'offset'     => 0,
            'ok'         => 0,
            'fail'       => 0,
            'blocked'    => 0,
        ], time());

        $batch = max(1, (int)$this->config->get('send_batch', 200));
        $minutes = max(1, (int)ceil($total / $batch));
        return ['total' => $total, 'minutes' => $minutes, 'batch' => $batch];
    }

    /**
     * ارسال چندپستی (تا ۵ پست) برای مخاطب انتخاب‌شده (users / admins / resellers)
     * @param list<array{from_chat: int, message_id: int}> $posts
     * @return array{total: int, minutes: int, batch: int}
     */
    public function enqueueMulti(string $mode, string $target, array $posts, int $ownerId): array
    {
        $batch = max(1, (int)$this->config->get('send_batch', 200));
        $targetIds = match ($target) {
            'admins'    => array_values(array_unique(array_merge([$ownerId], $this->admins->all()))),
            'resellers' => $this->users->resellerIds(),
            default     => null,
        };

        $total = $targetIds !== null ? count($targetIds) : $this->users->countAll();
        if ($total === 0) {
            return ['total' => 0, 'minutes' => 0, 'batch' => $batch];
        }

        foreach ($posts as $idx => $post) {
            $payload = [
                'mode'       => $mode,
                'from_chat'  => (int)$post['from_chat'],
                'message_id' => (int)$post['message_id'],
                'last_id'    => 0,
                'offset'     => 0,
                'ok'         => 0,
                'fail'       => 0,
                'blocked'    => 0,
            ];
            if ($targetIds !== null) {
                $payload['retry_ids'] = $targetIds;
                $payload['target_only'] = true;
                $payload['total'] = $total;
            }
            $this->jobs->enqueue(JobQueue::TYPE_BROADCAST, $payload, time() + ($idx * 2));
        }

        $minutes = max(1, (int)ceil(($total * count($posts)) / $batch));
        return ['total' => $total, 'minutes' => $minutes, 'batch' => $batch];
    }

    /**
     * ارسال هدفمند به لیست مشخصی از کاربران (مثلاً از خروجی آمار بازه‌ای)
     * @param list<array{from_chat: int, message_id: int}> $posts
     * @param list<int> $userIds
     * @return array{total: int, minutes: int, batch: int}
     */
    public function enqueueToUserIds(string $mode, array $posts, array $userIds): array
    {
        $targetIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0)));
        if ($targetIds === []) {
            return ['total' => 0, 'minutes' => 0, 'batch' => max(1, (int)$this->config->get('send_batch', 200))];
        }
        return $this->enqueuePayloadList($mode, $posts, $targetIds);
    }

    /**
     * @param list<array{from_chat: int, message_id: int}> $posts
     * @param list<int> $targetIds
     * @return array{total: int, minutes: int, batch: int}
     */
    private function enqueuePayloadList(string $mode, array $posts, array $targetIds): array
    {
        $batch = max(1, (int)$this->config->get('send_batch', 200));
        $total = count($targetIds);
        foreach ($posts as $idx => $post) {
            $this->jobs->enqueue(JobQueue::TYPE_BROADCAST, [
                'mode'        => $mode,
                'from_chat'   => (int)$post['from_chat'],
                'message_id'  => (int)$post['message_id'],
                'last_id'     => 0,
                'offset'      => 0,
                'ok'          => 0,
                'fail'        => 0,
                'blocked'     => 0,
                'retry_ids'   => $targetIds,
                'target_only' => true,
                'total'       => $total,
            ], time() + ($idx * 2));
        }
        $minutes = max(1, (int)ceil(($total * count($posts)) / $batch));
        return ['total' => $total, 'minutes' => $minutes, 'batch' => $batch];
    }

    public function cancel(): bool
    {
        $cancelled = false;
        while (($job = $this->jobs->findPending(JobQueue::TYPE_BROADCAST)) !== null) {
            $this->jobs->cancel((int)$job['id']);
            $cancelled = true;
        }
        return $cancelled;
    }
}
