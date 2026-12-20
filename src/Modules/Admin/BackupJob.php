<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\App;
use Uploderbot\Core\JobQueue;
use Uploderbot\Shared\Jalali;
use Uploderbot\Shared\Lang;

/**
 * کار تهیه و ارسال بکاپ خودکار دیتابیس (.sql.gz) به مالک/ادمین‌های اصلی
 */
final class BackupJob
{
    private const int TELEGRAM_MAX_UPLOAD_BYTES = 52428800; // 50 MB Bot API limit

    /** @param array<string, mixed> $job @param array<string, mixed> $payload */
    public static function handle(App $app, JobQueue $queue, array $job, array $payload): string
    {
        /** @var BackupService $backup */
        $backup = $app->make(BackupService::class);
        $file = $backup->createCompressedDump();
        $sizeBytes = (int)@filesize($file);
        $sizeKb = round((float)$sizeBytes / 1024, 1);

        try {
            $target = (int)($payload['chat_id'] ?? 0);
            if ($target > 0) {
                $recipients = [$target];
            } else {
                $recipients = $app->auth()->configAdminIds();
                foreach (['storage_channel', 'log_group'] as $key) {
                    $extra = trim((string)$app->settings()->get($key, ''));
                    if ($extra !== '' && is_numeric($extra)) {
                        $recipients[] = (int)$extra;
                    }
                }
                $recipients = array_values(array_unique($recipients));
            }
            if ($sizeBytes > self::TELEGRAM_MAX_UPLOAD_BYTES) {
                $sizeMb = round($sizeBytes / 1048576, 1);
                $app->logger()->error("backup: فایل بکاپ ({$sizeMb} MB) از سقف 50MB تلگرام بزرگ‌تر است.");
                foreach ($recipients as $chatTarget) {
                    $lang = $chatTarget > 0 ? $app->users()->langOf($chatTarget) : 'fa';
                    $app->api()->withLang($lang, static fn () => $app->api()->sendText(
                        Lang::t('backup_too_large', $lang, ['MB' => $sizeMb]),
                        null,
                        null,
                        $chatTarget
                    ));
                }
                return JobQueue::RESULT_DONE;
            }
            $sentAny = false;
            foreach ($recipients as $chatTarget) {
                $lang = $chatTarget > 0 ? $app->users()->langOf($chatTarget) : 'fa';
                $dateStr = $lang === 'en' ? date('Y-m-d H:i') : Jalali::date('Y/m/d H:i');
                $caption = Lang::t('backup_caption', $lang, ['DATE' => $dateStr, 'SIZE' => $sizeKb]);
                $res = $app->api()->withLang($lang, static fn () => $app->api()->sendDocumentFile($chatTarget, $file, $caption));
                if ($res && !empty($res->ok)) {
                    $sentAny = true;
                }
            }
            return $sentAny ? JobQueue::RESULT_DONE : JobQueue::RESULT_FAIL;
        } finally {
            @unlink($file);
        }
    }
}
