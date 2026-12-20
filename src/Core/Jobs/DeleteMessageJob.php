<?php
declare(strict_types=1);

namespace Uploderbot\Core\Jobs;

use Uploderbot\Core\App;
use Uploderbot\Core\JobQueue;

/**
 * کار حذف پیام (تایمر حذف رسانه)
 *
 * مثل رفتار قبلی cleaner: حتی اگر پیام در تلگرام یافت نشود، کار بسته
 * می‌شود تا حلقه بی‌پایان ایجاد نشود.
 */
final class DeleteMessageJob
{
    /** @param array<string, mixed> $payload */
    public static function handle(App $app, JobQueue $queue, array $job, array $payload): string
    {
        $rawChat = $payload['chat_id'] ?? 0;
        $chatId = (is_string($rawChat) && !is_numeric($rawChat)) ? trim($rawChat) : (int)$rawChat;
        $res = $app->api()->deleteMessage(
            (int)($payload['message_id'] ?? 0),
            $chatId
        );
        if ($res === null || (empty($res->ok) && (int)($res->error_code ?? 0) === 429)) {
            return JobQueue::RESULT_FAIL;
        }
        return JobQueue::RESULT_DONE;
    }
}
