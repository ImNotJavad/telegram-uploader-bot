<?php
declare(strict_types=1);

namespace Uploderbot\Core;

use Uploderbot\Shared\Enums\JobResult;
use Uploderbot\Shared\Enums\JobStatus;

/**
 * صف کارهای زمان‌بندی‌شده (ارسال همگانی، تایمر حذف/ویرایش، وب‌هوک صف‌شده، بکاپ خودکار)
 */
final class JobQueue
{
    public const string STATUS_PENDING = JobStatus::Pending->value;
    public const string STATUS_DONE    = JobStatus::Done->value;
    public const string STATUS_FAILED  = JobStatus::Failed->value;

    public const string RESULT_DONE       = JobResult::Done->value;
    public const string RESULT_RESCHEDULE = JobResult::Reschedule->value;
    public const string RESULT_FAIL       = JobResult::Fail->value;

    public const string TYPE_BROADCAST      = 'broadcast';
    public const string TYPE_DELETE_MSG     = 'delete_message';
    public const string TYPE_EDIT_NOTICE    = 'edit_notice';
    public const string TYPE_WEBHOOK_UPDATE = 'webhook_update';
    public const string TYPE_BACKUP         = 'backup';
    public const string TYPE_SCHED_CHANNEL  = 'sched_channel_post';

    public const int MAX_ATTEMPTS = 3;

    /** @var array<string, callable|array{0: class-string, 1: string}> */
    private array $handlers = [];

    public function __construct(
        private readonly Database $db,
        private readonly Logger $logger,
    ) {}

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function registerHandler(string $type, callable|array $handler): void
    {
        $this->handlers[$type] = $handler;
    }

    /** @return array<string, callable|array{0: class-string, 1: string}> */
    public function registeredHandlers(): array
    {
        return $this->handlers;
    }

    /** @param array<string, mixed> $payload */
    public function enqueue(string $type, array $payload, ?int $dueAt = null): int
    {
        $this->db->insert('jobs', [
            'type'     => $type,
            'payload'  => (string)json_encode($payload, JSON_UNESCAPED_UNICODE),
            'due_at'   => $dueAt ?? time(),
            'status'   => JobStatus::Pending->value,
            'attempts' => 0,
            'created'  => time(),
        ]);
        return $this->db->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->first('jobs', '*', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function findPending(string $type): ?array
    {
        return $this->db->first('jobs', '*', [
            'type'   => $type,
            'status' => JobStatus::Pending->value,
            'ORDER'  => ['id' => 'ASC'],
        ]);
    }

    public function isRunning(string $type): bool
    {
        return $this->findPending($type) !== null;
    }

    /** ثانیه‌های باقی‌مانده تا اولین کار سررسید آینده (یا null اگر کاری نباشد) */
    public function secondsUntilNextDue(): ?int
    {
        $row = $this->db->fetchOne(
            'SELECT MIN(due_at) AS next_due FROM jobs WHERE status = :status',
            [':status' => JobStatus::Pending->value]
        );
        if ($row === null || $row['next_due'] === null) {
            return null;
        }
        return max(0, (int)$row['next_due'] - time());
    }

    /** @return array{pending: int, done: int, failed: int} */
    public function statusCounts(): array
    {
        $rows = $this->db->fetchAll('SELECT status, COUNT(*) AS cnt FROM jobs GROUP BY status');
        $out = ['pending' => 0, 'done' => 0, 'failed' => 0];
        foreach ($rows as $row) {
            $st = (string)($row['status'] ?? '');
            if (isset($out[$st])) {
                $out[$st] = (int)$row['cnt'];
            }
        }
        return $out;
    }

    /** @param array<string, mixed> $payload */
    public function update(int $id, array $payload, ?int $dueAt = null, ?string $status = null): void
    {
        $data = ['payload' => (string)json_encode($payload, JSON_UNESCAPED_UNICODE)];
        if ($dueAt !== null) {
            $data['due_at'] = $dueAt;
        }
        if ($status !== null) {
            $data['status'] = $status;
        } else {
            $data['attempts'] = 0;
        }
        $this->db->update('jobs', $data, ['id' => $id]);
    }

    public function complete(int $id): void
    {
        $this->db->update('jobs', ['status' => JobStatus::Done->value], ['id' => $id]);
    }

    public function cancel(int $id): void
    {
        $this->complete($id);
    }

    public function processDue(App $app, int $limit = 50): int
    {
        $jobs = $this->db->select('jobs', '*', [
            'status'     => JobStatus::Pending->value,
            'due_at[<=]' => time(),
            'ORDER'      => ['due_at' => 'ASC'],
            'LIMIT'      => $limit,
        ]);

        $processed = 0;
        foreach ($jobs as $job) {
            $now = time();
            $jobId = (int)$job['id'];
            $type = (string)$job['type'];
            $currentAttempts = (int)$job['attempts'];

            if ($currentAttempts >= self::MAX_ATTEMPTS) {
                $claimFailed = $this->db->query(
                    'UPDATE jobs SET status = :failed WHERE id = :id AND status = :status AND due_at <= :now',
                    [
                        ':failed' => JobStatus::Failed->value,
                        ':id'     => $jobId,
                        ':status' => JobStatus::Pending->value,
                        ':now'    => $now,
                    ]
                );
                if ($claimFailed->rowCount() === 1) {
                    $this->logger->withTrace("job:{$jobId}:{$type}", function () use ($app, $job, $currentAttempts): void {
                        $this->failJobAndNotify($app, $job, $currentAttempts, 'max_attempts_reached');
                    });
                }
                continue;
            }

            $claim = $this->db->query(
                'UPDATE jobs SET due_at = :lease, attempts = attempts + 1 WHERE id = :id AND status = :status AND due_at <= :now AND attempts < :max',
                [
                    ':lease'  => $now + 300,
                    ':id'     => $jobId,
                    ':status' => JobStatus::Pending->value,
                    ':now'    => $now,
                    ':max'    => self::MAX_ATTEMPTS,
                ]
            );
            if ($claim->rowCount() !== 1) {
                continue;
            }
            $attempts = $currentAttempts + 1;
            $processed++;

            $this->logger->withTrace("job:{$jobId}:{$type}", function () use ($app, $job, $jobId, $type, $attempts): void {
                $payload = json_decode((string)($job['payload'] ?? '[]'), true);
                if (!is_array($payload)) {
                    $payload = [];
                }

                $handler = $this->handlers[$type] ?? null;
                if ($handler === null) {
                    $this->failJobAndNotify($app, $job, $attempts, 'missing_handler');
                    return;
                }

                try {
                    $result = $handler($app, $this, $job, $payload);
                } catch (\Throwable $e) {
                    $this->logger->exception($e, "job:{$type}:{$jobId}");
                    $result = JobResult::Fail;
                }

                $normalized = match (true) {
                    $result instanceof JobResult => $result,
                    $result === true, $result === self::RESULT_DONE => JobResult::Done,
                    $result === self::RESULT_RESCHEDULE => JobResult::Reschedule,
                    default => JobResult::Fail,
                };

                if ($normalized === JobResult::Done) {
                    $fresh = $this->find($jobId);
                    if ($fresh !== null && $fresh['status'] === JobStatus::Pending->value) {
                        $this->complete($jobId);
                    }
                    return;
                }

                if ($normalized === JobResult::Reschedule) {
                    return;
                }

                if ($attempts >= self::MAX_ATTEMPTS) {
                    $this->failJobAndNotify($app, $job, $attempts, 'handler_failed');
                } else {
                    $this->db->update('jobs', ['due_at' => time() + 120], ['id' => $jobId]);
                }
            });
        }
        return $processed;
    }

    /** @param array<string, mixed> $job */
    private function failJobAndNotify(App $app, array $job, int $attempts, string $reason): void
    {
        $jobId = (int)$job['id'];
        $type = (string)$job['type'];
        $this->db->update('jobs', ['status' => JobStatus::Failed->value], ['id' => $jobId]);
        $this->logger->error("jobs: کار {$type} id={$jobId} پس از {$attempts} تلاش ناموفق متوقف شد ({$reason})");

        try {
            $ownerId = (int)$app->config()->get('owner', 0);
            if ($ownerId <= 0) {
                $ownerId = $app->settings()->int('owner', 0);
            }
            if ($ownerId <= 0) {
                $ownerId = (int)($app->auth()->configAdminIds()[0] ?? 0);
            }
            if ($ownerId > 0) {
                $ownerLang = $app->users()->langOf($ownerId);
                $app->api()->withLang($ownerLang, static fn () => $app->api()->sendText(
                    \Uploderbot\Shared\Lang::t('job_failed_alert', $ownerLang, ['TYPE' => $type, 'ID' => $jobId, 'ATTEMPTS' => $attempts]),
                    null,
                    null,
                    $ownerId
                ));
            }
        } catch (\Throwable $e) {
            $this->logger->warn("jobs: ارسال هشدار خطای جاب {$jobId} به مالک ناموفق بود: " . $e->getMessage());
        }
    }

    public function pruneDone(int $olderThanSeconds = 604800, int $limit = 1000): int
    {
        $cutoff = time() - max(60, $olderThanSeconds);
        $limit = max(1, $limit);
        if ($this->db->driver() === 'mysql') {
            $stmt = $this->db->query(
                "DELETE FROM jobs WHERE status = :status AND due_at < :cutoff LIMIT {$limit}",
                [':status' => JobStatus::Done->value, ':cutoff' => $cutoff]
            );
            return $stmt->rowCount();
        }
        $stmt = $this->db->query(
            "DELETE FROM jobs WHERE id IN (SELECT id FROM jobs WHERE status = :status AND due_at < :cutoff LIMIT {$limit})",
            [':status' => JobStatus::Done->value, ':cutoff' => $cutoff]
        );
        return $stmt->rowCount();
    }

    public function pruneAuditLogs(int $olderThanSeconds = 2592000, int $limit = 1000): int
    {
        $cutoff = time() - max(60, $olderThanSeconds);
        $limit = max(1, $limit);
        try {
            if ($this->db->driver() === 'mysql') {
                $stmt = $this->db->query(
                    "DELETE FROM audit_logs WHERE created_at < :cutoff LIMIT {$limit}",
                    [':cutoff' => $cutoff]
                );
                return $stmt->rowCount();
            }
            $stmt = $this->db->query(
                "DELETE FROM audit_logs WHERE id IN (SELECT id FROM audit_logs WHERE created_at < :cutoff LIMIT {$limit})",
                [':cutoff' => $cutoff]
            );
            return $stmt->rowCount();
        } catch (\Throwable $e) {
            $this->logger->debugThrottled('prune_audit_logs', 'jobs: pruneAuditLogs skipped: ' . $e->getMessage(), 300);
            return 0;
        }
    }
}
