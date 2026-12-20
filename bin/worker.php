<?php
declare(strict_types=1);

/**
 * دیمون دائمی پردازش صف برای VPS (با پشتیبانی blPop لحظه‌ای Redis و قفل‌های موقت)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/src/bootstrap.php';

$options       = getopt('', ['once', 'stop-when-empty', 'sleep:', 'max-jobs:', 'max-memory:']);
$once          = isset($options['once']);
$stopWhenEmpty = isset($options['stop-when-empty']);
$sleepMs       = max(50, (int)($options['sleep'] ?? 250));
$maxJobs       = max(1, (int)($options['max-jobs'] ?? 1000));
$maxMemoryMb   = max(32, (int)($options['max-memory'] ?? 128));

$shouldStop = false;
if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, static function () use (&$shouldStop): void { $shouldStop = true; });
    pcntl_signal(SIGINT, static function () use (&$shouldStop): void { $shouldStop = true; });
}

$app = Uploderbot\Core\App::boot(UPLODERBOT_ROOT);
$totalProcessed = 0;
$lastPruneAt = 0;

/** @var Uploderbot\Modules\Locks\LockService $lockService */
$lockService = $app->make(Uploderbot\Modules\Locks\LockService::class);
$vpsConf = (array)$app->config()->get('vps', []);

while (!$shouldStop) {
    $app->db()->ensureConnected();
    $tickWorked = 0;

    // ۱) تخلیه صف آپدیت‌های Redis (در صورت فعال‌بودن)
    $redis = $app->cache()->redisClient();
    if ($redis !== null) {
        for ($i = 0; $i < 25; $i++) {
            try {
                $raw = $redis->lPop('ub_updates:queue');
            } catch (\Throwable $e) {
                $app->cache()->tripRedisCircuit('worker_lpop: ' . $e->getMessage());
                break;
            }
            if (!is_string($raw) || $raw === '') {
                break;
            }
            $app->safeHandleRawJson($raw);
            $tickWorked++;
            $totalProcessed++;
        }
    }

    // ۲) پردازش کارهای سررسید دیتابیس
    $jobsCount = $app->jobs()->processDue($app, 50);
    $tickWorked += $jobsCount;
    $totalProcessed += $jobsCount;

    // ۳) نگهداری دوره‌ای هر ۶۰ ثانیه: تپش قلب ورکر، قفل موقت، کش/لاگ، بکاپ روزانه خودکار
    $now = time();
    if ($now - $lastPruneAt >= 60) {
        $app->cache()->set('worker:heartbeat', (string)$now, 300);
        // تنظیمات ممکن است توسط پروسه دیگری (پنل روی وب‌هوک) عوض شود
        $app->settings()->load(true);
        $app->cache()->prune();
        $app->logger()->prune(3);
        $app->jobs()->pruneDone(604800, 1000);
        $app->jobs()->pruneAuditLogs(2592000, 1000);
        $lockService->processExpiredLocks();

        if (!empty($vpsConf['auto_backup'])) {
            $acquired = false;
            $redis = $app->cache()->redisClient();
            if ($redis !== null) {
                try {
                    $acquired = (bool)$redis->set('ub_backup:daily_lock', (string)$now, ['NX', 'EX' => 86400]);
                } catch (\Throwable $e) {
                    $app->cache()->tripRedisCircuit('worker_backup_lock: ' . $e->getMessage());
                    $acquired = false;
                }
            } elseif ($app->cache()->get('backup:last_daily') === null) {
                $app->cache()->set('backup:last_daily', (string)$now, 86400);
                $acquired = true;
            }
            if ($acquired) {
                $app->jobs()->enqueue(Uploderbot\Core\JobQueue::TYPE_BACKUP, [], $now);
            }
        }

        if ($app->cache()->get('watchdog:last_run') === null) {
            $app->cache()->set('watchdog:last_run', (string)$now, 900);
            try {
                /** @var Uploderbot\Modules\Analytics\StatsService $statsSvc */
                $statsSvc = $app->make(Uploderbot\Modules\Analytics\StatsService::class);
                $ownerId = $app->settings()->int('owner', 0) ?: (int)$app->config()->get('owner', 0);
                if ($ownerId > 0) {
                    $ownerLang = $app->users()->langOf($ownerId);
                    $alerts = $statsSvc->watchdogAlerts(UPLODERBOT_ROOT, $ownerLang);
                    if ($alerts !== []) {
                        $app->api()->withLang($ownerLang, static fn () => $app->api()->sendText(implode("\n", $alerts), null, null, $ownerId));
                    }
                }
            } catch (\Throwable $e) {
                $app->logger()->warnThrottled('worker_watchdog', 'worker watchdog error: ' . $e->getMessage(), 300);
            }
        }

        $app->plugins()->fire('cron.tick', ['app' => $app]);
        $lastPruneAt = $now;
    }

    if ($once || ($stopWhenEmpty && $tickWorked === 0)) {
        break;
    }
    if ($totalProcessed >= $maxJobs) {
        $app->logger()->info("worker: restart threshold reached ({$totalProcessed} jobs)");
        break;
    }
    if ((memory_get_usage(true) / 1048576) >= $maxMemoryMb) {
        $app->logger()->info('worker: memory threshold reached, exiting cleanly for Supervisor respawn');
        break;
    }

    if ($tickWorked === 0) {
        // در صورت فعال‌بودن Redis: انتظار رویدادمحور با blPop (به‌جای polling خالی)
        $redis = $app->cache()->redisClient();
        if ($redis !== null) {
            $nextDue = $app->jobs()->secondsUntilNextDue();
            if ($nextDue === null || $nextDue >= 1) {
                try {
                    $item = $redis->blPop(['ub_updates:queue'], 1);
                    if (is_array($item) && isset($item[1]) && is_string($item[1]) && $item[1] !== '') {
                        $app->safeHandleRawJson($item[1]);
                        $totalProcessed++;
                    }
                    continue;
                } catch (\Throwable $e) {
                    $app->cache()->tripRedisCircuit('worker_blpop: ' . $e->getMessage());
                }
            }
        }
        usleep($sleepMs * 1000);
    }
}

$app->db()->close();
