<?php
declare(strict_types=1);

namespace Uploderbot\Core\Jobs;

use Uploderbot\Core\App;
use Uploderbot\Core\JobQueue;
use Uploderbot\Shared\Lang;

/**
 * کار ویرایش پیام به اطلاعیه انقضا
 */
final class EditNoticeJob
{
    /** @param array<string, mixed> $job @param array<string, mixed> $payload */
    public static function handle(App $app, JobQueue $queue, array $job, array $payload): string
    {
        $chatId = (int)($payload['chat_id'] ?? 0);
        $lang = $chatId > 0 ? $app->users()->langOf($chatId) : 'fa';
        $stockFa = trim((string)$app->config()->get('expired_text', ''));
        $expiredText = ($lang === 'en' || $stockFa === '')
            ? Lang::t('default_expired', $lang)
            : $stockFa;
        $res = $app->api()->withLang($lang, static fn () => $app->api()->editText(
            (int)($payload['message_id'] ?? 0),
            $expiredText,
            null,
            $chatId
        ));
        if ($res === null || (empty($res->ok) && (int)($res->error_code ?? 0) === 429)) {
            return JobQueue::RESULT_FAIL;
        }
        return JobQueue::RESULT_DONE;
    }
}
