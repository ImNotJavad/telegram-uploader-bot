<?php
declare(strict_types=1);

/**
 * ورودی یکپارچه کرون — uploderbot (سازگار با اجرای تک‌باره یا کرون سنتی)
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

$app = Uploderbot\Core\App::boot(UPLODERBOT_ROOT);

$cronKey = (string)$app->config()->get('cron_key', '');
if (PHP_SAPI !== 'cli') {
    $given = (string)($_GET['key'] ?? '');
    if ($cronKey === '' || !hash_equals($cronKey, $given)) {
        http_response_code(403);
        exit('forbidden');
    }
}

$lockDir = $app->rootDir() . '/storage/locks';
if (!is_dir($lockDir)) {
    @mkdir($lockDir, 0755, true);
}
$lockFp = is_dir($lockDir) ? @fopen($lockDir . '/cron.lock', 'c') : false;
if ($lockFp !== false && !flock($lockFp, LOCK_EX | LOCK_NB)) {
    fclose($lockFp);
    $app->db()->close();
    echo "cron already running\n";
    exit(0);
}

$app->cache()->prune();
$app->logger()->prune(3);
/** @var Uploderbot\Modules\Locks\LockService $lockService */
$lockService = $app->make(Uploderbot\Modules\Locks\LockService::class);
$lockService->processExpiredLocks();
$app->plugins()->fire('cron.tick', ['app' => $app]);

$processed = $app->jobs()->processDue($app, 50);
$app->jobs()->pruneDone(604800, 1000);
$app->jobs()->pruneAuditLogs(2592000, 1000);

if ($app->cache()->get('watchdog:last_run') === null) {
    $app->cache()->set('watchdog:last_run', (string)time(), 900);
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
}

echo "jobs processed: {$processed}\n";
if ($lockFp !== false) {
    flock($lockFp, LOCK_UN);
    fclose($lockFp);
}
$app->db()->close();
