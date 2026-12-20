<?php
declare(strict_types=1);

namespace Uploderbot\Core\Jobs;

use Uploderbot\Core\App;
use Uploderbot\Core\JobQueue;

/**
 * پردازش آپدیت‌های صف‌شده وب‌هوک در ورکر VPS (حالت webhook_queue)
 */
final class WebhookUpdateJob
{
    /** @param array<string, mixed> $job @param array<string, mixed> $payload */
    public static function handle(App $app, JobQueue $queue, array $job, array $payload): string
    {
        $raw = $payload['raw'] ?? '';
        if (is_string($raw) && $raw !== '') {
            $app->handleRawJson($raw);
        } elseif (is_array($raw) && $raw !== []) {
            $obj = json_decode((string)json_encode($raw, JSON_UNESCAPED_UNICODE));
            if (is_object($obj)) {
                $app->handleUpdate($obj);
            }
        }
        return JobQueue::RESULT_DONE;
    }
}
