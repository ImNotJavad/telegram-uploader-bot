<?php
declare(strict_types=1);

/**
 * وب‌هوک سریع VPS — پاسخ آنی 200 به تلگرام و پردازش درجا بدون loopback HTTP
 * یا قرار دادن در صف ورکر (در صورت فعال‌بودن vps.webhook_queue)
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

$cfg = Uploderbot\Core\Config::load(UPLODERBOT_ROOT);
$installKey = (string)$cfg->get('install_key', '');
$receivedSecret = (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
// همیشه secret_token را بررسی کن (fail-closed). قبلاً با install_key خالی/CHANGE-ME
// بررسی رد می‌شد و هر کسی می‌توانست آپدیت جعلی با آیدی مالک بفرستد.
// فرمول دقیقاً همان bin/setwebhook.php است، پس وب‌هوک‌های ثبت‌شده فعلی معتبر می‌مانند.
if (PHP_SAPI !== 'cli') {
    $botToken = (string)$cfg->get('token', '');
    $expectedSecret = substr(hash('sha256', $installKey . $botToken), 0, 24);
    if ($botToken === '' || $receivedSecret === '' || !hash_equals($expectedSecret, $receivedSecret)) {
        http_response_code(403);
        exit('forbidden');
    }
}

$rawBody = (string)file_get_contents('php://input', false, null, 0, 1048576);
if ($rawBody === '') {
    http_response_code(200);
    echo 'ok';
    exit(0);
}
if (!is_object(json_decode($rawBody, false))) {
    http_response_code(400);
    header('Content-Type: text/plain');
    echo 'invalid payload';
    exit(0);
}

$vpsConf = (array)$cfg->get('vps', []);
$useQueue = !empty($vpsConf['webhook_queue']);

if (!$useQueue) {
    ignore_user_abort(true);
    Uploderbot\Core\App::finishHttpResponse('ok');

    $app = Uploderbot\Core\App::boot(UPLODERBOT_ROOT);
    $app->safeHandleRawJson($rawBody, 'webhook');
    $app->db()->close();
    exit(0);
}

// حالت صف غیرهمگام VPS (پوش در Redis یا جدول jobs برای پردازش توسط bin/worker.php)
$queued = false;
$redisErr = '';
$redisConf = (array)$cfg->get('redis', []);
if (!empty($redisConf['enabled']) && extension_loaded('redis') && class_exists(\Redis::class)) {
    try {
        $r = new \Redis();
        if ($r->connect((string)($redisConf['host'] ?? '127.0.0.1'), (int)($redisConf['port'] ?? 6379), 1.0)) {
            $pass = (string)($redisConf['password'] ?? '');
            if ($pass !== '') {
                $r->auth($pass);
            }
            $dbIdx = (int)($redisConf['database'] ?? 0);
            if ($dbIdx > 0) {
                $r->select($dbIdx);
            }
            $r->rPush('ub_updates:queue', $rawBody);
            $queued = true;
        } else {
            $redisErr = 'connect returned false';
        }
    } catch (\Throwable $e) {
        $redisErr = $e->getMessage();
        $queued = false;
    }
}

if (!$queued) {
    $app = Uploderbot\Core\App::bootCore(UPLODERBOT_ROOT);
    if ($redisErr !== '') {
        $app->logger()->warnThrottled('webhook_redis_queue', 'webhook: ارسال به صف Redis ناموفق بود (fallback به DB): ' . $redisErr, 60);
    }
    $queue = new Uploderbot\Core\JobQueue($app->db(), $app->logger());
    $queue->enqueue(Uploderbot\Core\JobQueue::TYPE_WEBHOOK_UPDATE, ['raw' => $rawBody], time());
    $app->db()->close();
}

http_response_code(200);
header('Content-Type: text/plain');
echo 'ok';
