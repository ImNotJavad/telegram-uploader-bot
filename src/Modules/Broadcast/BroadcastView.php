<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Broadcast;

use Uploderbot\Shared\Lang;

/**
 * قالب‌های گزارش صف و نتیجه ارسال همگانی (دوزبانه FA + EN)
 */
final class BroadcastView
{
    public static function broadcastQueued(int $total, int $minutes, int $batch, string $lang = 'fa'): string
    {
        return Lang::t('bc_queued', $lang, [
            'TOTAL' => $total,
            'MIN'   => $minutes,
            'BATCH' => $batch,
        ]);
    }

    public static function broadcastReport(string $mode, int $total, int $ok, int $fail, string $lang = 'fa'): string
    {
        return Lang::t('bc_report', $lang, [
            'MODE'  => Lang::t($mode === 'copy' ? 'bc_report_mode_copy' : 'bc_report_mode_fwd', $lang),
            'TOTAL' => $total,
            'OK'    => $ok,
            'FAIL'  => $fail,
        ]);
    }
}
