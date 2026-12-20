<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Upload;

use Uploderbot\Core\App;
use Uploderbot\Core\JobQueue;
use Uploderbot\Shared\Lang;

/**
 * ارسال زمان‌بندی‌شده بسته رسانه به چنل رسانه (دوزبانه FA + EN)
 */
final class ScheduledChannelPostJob
{
    public const string TYPE = JobQueue::TYPE_SCHED_CHANNEL;

    /** @param array<string, mixed> $job @param array<string, mixed> $payload */
    public static function handle(App $app, JobQueue $queue, array $job, array $payload): string
    {
        $code = (string)($payload['code'] ?? '');
        $adminId = (int)($payload['admin_id'] ?? 0);
        if ($code === '') {
            return JobQueue::RESULT_DONE;
        }
        $lang = $adminId > 0 ? $app->users()->langOf($adminId) : 'fa';
        $channel = (string)$app->settings()->get('media_channel', '');
        if ($channel === '') {
            if ($adminId > 0) {
                $app->api()->withLang($lang, static fn () => $app->api()->sendText(
                    Lang::t('sched_job_no_ch', $lang, ['CODE' => $code]),
                    null,
                    null,
                    $adminId
                ));
            }
            return JobQueue::RESULT_DONE;
        }
        $buttons = is_array($payload['buttons'] ?? null) ? $payload['buttons'] : [];
        $autoDel = (int)($payload['auto_delete'] ?? 0);
        /** @var UploadService $upload */
        $upload = $app->make(UploadService::class);
        $app->api()->withLang($lang, static fn () => $upload->postToMediaChannel($code, $buttons, $autoDel, $lang));
        if ($adminId > 0) {
            $app->api()->withLang($lang, static fn () => $app->api()->sendText(
                Lang::t('sched_job_done', $lang, ['CODE' => $code]),
                null,
                null,
                $adminId
            ));
        }
        return JobQueue::RESULT_DONE;
    }
}
