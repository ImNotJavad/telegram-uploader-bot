<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Analytics;

use Uploderbot\Shared\Lang;

/**
 * قالب‌های گزارش آمار و سلامت سیستم (دوزبانه FA + EN)
 */
final class AnalyticsView
{
    public static function statsText(
        string $status,
        int $total,
        int $active,
        float $percent,
        int $blocked,
        int $banned,
        int $admins,
        int $mediaCount,
        int $withPass,
        string $lang = 'fa',
    ): string {
        return Lang::t('stats_summary', $lang, [
            'STATUS'  => $status,
            'TOTAL'   => $total,
            'ACTIVE'  => $active,
            'PERCENT' => $percent,
            'BLOCKED' => $blocked,
            'BANNED'  => $banned,
            'ADMINS'  => $admins,
            'MEDIA'   => $mediaCount,
            'PASS'    => $withPass,
        ]);
    }

    /** @param array<string, mixed> $h */
    public static function healthText(array $h, string $lang = 'fa'): string
    {
        $dbText    = ($h['db_ok'] ?? true) ? "✅ ({$h['db_ms']} ms)" : Lang::t('health_db_err', $lang);
        $cacheText = !empty($h['cache_ok']) ? Lang::t('health_cache_ok', $lang) : Lang::t('health_db_err', $lang);
        $redisText = match (true) {
            !empty($h['redis_ping'])         => Lang::t('health_redis_ok', $lang),
            !empty($h['redis_circuit_open']) => '⚠️ Circuit Open (' . (int)($h['redis_cooldown'] ?? 0) . 's)',
            !empty($h['redis_enabled'])      => Lang::t('health_redis_down', $lang),
            default                          => Lang::t('disabled_label', $lang),
        };
        $apcuText = !empty($h['apcu']) ? Lang::t('enabled_label', $lang) : Lang::t('disabled_label', $lang);
        $workerHb = !empty($h['worker_heartbeat'])
            ? date('Y-m-d H:i:s', (int)$h['worker_heartbeat'])
            : Lang::t('health_hb_none', $lang);

        $diskText = ($h['disk_free_gb'] ?? null) !== null && ($h['disk_total_gb'] ?? null) !== null
            ? Lang::t('health_disk_val', $lang, [
                'FREE'  => $h['disk_free_gb'],
                'TOTAL' => $h['disk_total_gb'],
                'PCT'   => $h['disk_free_pct'],
            ])
            : Lang::t('unknown', $lang);

        $chTotal = (int)($h['channels_total'] ?? 0);
        $chOk    = (int)($h['channels_ok'] ?? 0);
        $chBroken = array_values(array_filter(array_map('strval', (array)($h['channels_broken'] ?? []))));
        $sep = $lang === 'en' ? ', ' : '، ';
        if ($chTotal === 0) {
            $chText = Lang::t('health_ch_none', $lang);
        } elseif ($chBroken === []) {
            $chText = Lang::t('health_ch_ok', $lang, ['OK' => $chOk, 'TOTAL' => $chTotal]);
        } else {
            $brokenSafe = implode($sep, array_map(
                static fn (string $c): string => htmlspecialchars($c, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                $chBroken
            ));
            $chText = Lang::t('health_ch_broken', $lang, ['OK' => $chOk, 'TOTAL' => $chTotal, 'LIST' => $brokenSafe]);
        }

        $logSizeKb = (float)($h['log_size_kb'] ?? 0);

        return Lang::t('health_report', $lang, [
            'PHP'       => (string)$h['php'],
            'DB_DRIVER' => (string)$h['db_driver'],
            'DB_TEXT'   => $dbText,
            'CACHE'     => $cacheText,
            'REDIS'     => $redisText,
            'APCU'      => $apcuText,
            'MEM'       => $h['memory_mb'],
            'DISK'      => $diskText,
            'CH'        => $chText,
            'PENDING'   => $h['jobs_pending'],
            'DONE'      => $h['jobs_done'],
            'FAILED'    => $h['jobs_failed'],
            'HB'        => $workerHb,
            'ERRS'      => $h['log_errors'],
            'LOG_KB'    => $logSizeKb,
        ]);
    }
}
