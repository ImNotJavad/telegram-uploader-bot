<?php
declare(strict_types=1);

/**
 * long-polling و کنسول تست لایو ربات — uploderbot
 *
 * پرچم‌ها:
 *   --with-jobs       اجرای هم‌زمان صف jobs و قفل‌های زمان‌دار هر ۳ ثانیه (عالی برای تست لایو روی ویندوز)
 *   --clear-webhook   حذف خودکار وب‌هوک فعال پیش از شروع پولینگ
 *   --force           نادیده‌گرفتن هشدار فعال‌بودن وب‌هوک
 *   --diag            تست اتصال (getMe + getWebhookInfo) و خروج
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('فقط از خط فرمان اجرا شود.');
}

require_once dirname(__DIR__) . '/src/bootstrap.php';

function flushLiveLogLines(string $logDir, string &$activeMonth, int &$offset): void
{
    $ym = date('Y-m');
    if ($ym !== $activeMonth) {
        $activeMonth = $ym;
        $offset = 0;
    }
    $path = $logDir . '/error-' . $ym . '.log';
    if (!is_file($path)) {
        return;
    }
    clearstatcache(true, $path);
    $size = (int)@filesize($path);
    if ($size < $offset) {
        $offset = 0;
    }
    if ($size <= $offset) {
        return;
    }
    $fh = @fopen($path, 'rb');
    if ($fh === false) {
        return;
    }
    try {
        fseek($fh, $offset);
        $chunk = (string)stream_get_contents($fh);
        $offset += strlen($chunk);
    } finally {
        fclose($fh);
    }
    foreach (explode("\n", str_replace("\r\n", "\n", $chunk)) as $line) {
        $line = trim($line);
        if ($line !== '' && (str_contains($line, '] [warn] ') || str_contains($line, '] [error] '))) {
            echo "   [LOG] {$line}\n";
        }
    }
}

function formatPollUpdateSummary(object $update): string
{
    if (isset($update->message) && is_object($update->message)) {
        $m = $update->message;
        $uid = (int)($m->from->id ?? 0);
        $rawText = (string)($m->text ?? $m->caption ?? '');
        $kind = isset($m->photo) ? 'photo' : (isset($m->video) ? 'video' : (isset($m->document) ? 'doc' : 'msg'));
        $preview = $rawText !== '' ? mb_substr(str_replace(["\r", "\n"], ' ', $rawText), 0, 40) : $kind;
        return "{$kind} uid={$uid} \"" . $preview . '"';
    }
    if (isset($update->callback_query) && is_object($update->callback_query)) {
        $cb = $update->callback_query;
        $uid = (int)($cb->from->id ?? 0);
        $data = mb_substr((string)($cb->data ?? ''), 0, 45);
        return "callback uid={$uid} data=\"{$data}\"";
    }
    if (isset($update->inline_query) && is_object($update->inline_query)) {
        $iq = $update->inline_query;
        $uid = (int)($iq->from->id ?? 0);
        $q = mb_substr((string)($iq->query ?? ''), 0, 35);
        return "inline uid={$uid} q=\"{$q}\"";
    }
    return 'update';
}

$diagOnly     = in_array('--diag', $argv, true);
$withJobs     = in_array('--with-jobs', $argv, true);
$clearWebhook = in_array('--clear-webhook', $argv, true);
$force        = in_array('--force', $argv, true);

$app = Uploderbot\Core\App::boot(UPLODERBOT_ROOT);
$token = trim((string)$app->config()->get('token', ''));
if ($token === '') {
    echo "❌ توکن ربات تنظیم نشده است (BOT_TOKEN در .env.live / .env یا config/app.php).\n";
    exit(1);
}

$proxy = trim((string)$app->config()->get('proxy', ''));
$proxyDisplay = $proxy !== ''
    ? (string)(preg_replace('#([a-zA-Z0-9+.-]+://)[^/\s@]+:[^/\s@]+@#', '$1***@', $proxy) ?? $proxy)
    : '';
$driver = $app->db()->driver();
$owner = (int)$app->config()->get('owner', 0);

echo '🔌 بررسی اتصال به api.telegram.org' . ($proxyDisplay !== '' ? " (پراکسی: {$proxyDisplay})" : ' (مستقیم/VPN سیستم)') . "...\n";
$me = $app->api()->call('getMe');
if ($me === null) {
    echo "❌ اتصال به Telegram API برقرار نشد.\n";
    echo "   اگر روی اینترنت ایران هستید، VPN (حالت TUN) را روشن کنید یا BOT_PROXY را ست کنید.\n";
    exit(1);
}
if (empty($me->ok) || !isset($me->result->username)) {
    echo '❌ خطای تلگرام در getMe: ' . (string)($me->description ?? 'نامشخص') . "\n";
    exit(1);
}

echo "✅ متصل به @{$me->result->username} (id={$me->result->id}) | مالک={$owner} | DB={$driver}\n";

$info = $app->api()->call('getWebhookInfo');
$webhookUrl = ($info && !empty($info->ok) && isset($info->result->url)) ? (string)$info->result->url : '';

if ($diagOnly) {
    echo '🌐 وب‌هوک فعال: ' . ($webhookUrl !== '' ? $webhookUrl : 'ندارد (آماده Polling)') . "\n";
    echo '📝 سطح لاگ: ' . (string)$app->config()->get('log_level', 'info') . "\n";
    $app->db()->close();
    exit(0);
}

if ($webhookUrl !== '') {
    if ($clearWebhook) {
        $del = $app->api()->call('deleteWebhook', ['drop_pending_updates' => false]);
        if ($del && !empty($del->ok)) {
            echo "♻️ وب‌هوک قبلی حذف شد: {$webhookUrl}\n";
        } else {
            echo "❌ حذف وب‌هوک ناموفق بود.\n";
            exit(1);
        }
    } elseif (!$force) {
        echo "⛔ وب‌هوک فعال است: {$webhookUrl}\n";
        echo "   برای حذف و شروع تست لایو با --clear-webhook یا --force اجرا کنید.\n";
        exit(2);
    }
}

$pollTimeout = $withJobs ? 3 : 25;
echo '🤖 تست لایو (long-polling' . ($withJobs ? ' + JobQueue هر 3 ثانیه' : '') . ") شروع شد — Ctrl+C برای توقف\n";
echo "────────────────────────────────────────────────────────\n";

$logDir = dirname($app->rootDir() . '/' . (string)$app->config()->get('log_file', 'storage/logs/error.log'));
$logMonth = date('Y-m');
$initLogPath = $logDir . '/error-' . $logMonth . '.log';
$logOffset = is_file($initLogPath) ? (int)@filesize($initLogPath) : 0;

$offset = 0;
$lastJobTick = 0;
$lastMaintTick = 0;
$lastErrNotice = 0;

while (true) {
    $res = $app->api()->call('getUpdates', [
        'offset'          => $offset,
        'timeout'         => $pollTimeout,
        'allowed_updates' => json_encode(['message', 'edited_message', 'callback_query', 'inline_query', 'chat_member']),
    ]);

    if ($res && !empty($res->ok) && is_array($res->result)) {
        if ($res->result !== []) {
            $app->db()->ensureConnected();
        }
        foreach ($res->result as $update) {
            $offset = max($offset, (int)$update->update_id + 1);
            $ts = date('H:i:s');
            $summary = formatPollUpdateSummary($update);
            $t0 = microtime(true);
            try {
                $app->handleUpdate($update);
                $ms = (int)round((microtime(true) - $t0) * 1000);
                echo "[{$ts}] #{$update->update_id} {$summary} ({$ms}ms)\n";
            } catch (\Throwable $e) {
                $app->logger()->exception($e);
                echo "[{$ts}] ❌ #{$update->update_id} {$summary} -> {$e->getMessage()} @ {$e->getFile()}:{$e->getLine()}\n";
            }
            flushLiveLogLines($logDir, $logMonth, $logOffset);
        }
    } else {
        $now = time();
        if (($now - $lastErrNotice) >= 15) {
            $lastErrNotice = $now;
            $desc = ($res !== null && isset($res->description)) ? (string)$res->description : 'خطای شبکه/Timeout';
            echo '[' . date('H:i:s') . "] ⚠️ خطا در getUpdates: {$desc}\n";
            flushLiveLogLines($logDir, $logMonth, $logOffset);
        }
        sleep(2);
    }

    if ($withJobs) {
        $now = time();
        if (($now - $lastJobTick) >= 3) {
            $lastJobTick = $now;
            try {
                $app->db()->ensureConnected();
                $executed = $app->jobs()->processDue($app, 20);
                if ($executed > 0) {
                    echo '[' . date('H:i:s') . "] ⚙️ jobs executed: {$executed}\n";
                }
            } catch (\Throwable $e) {
                $app->logger()->exception($e);
                echo '[' . date('H:i:s') . "] ❌ job error: {$e->getMessage()}\n";
            }
            flushLiveLogLines($logDir, $logMonth, $logOffset);
        }
        if (($now - $lastMaintTick) >= 20) {
            $lastMaintTick = $now;
            try {
                // تنظیمات ممکن است توسط پروسه دیگری (پنل روی وب‌هوک / SQL دستی) عوض شود
                $app->settings()->load();
                $app->cache()->prune();
                /** @var Uploderbot\Modules\Locks\LockService $lockSvc */
                $lockSvc = $app->make(Uploderbot\Modules\Locks\LockService::class);
                $removed = $lockSvc->processExpiredLocks();
                if ($removed > 0) {
                    echo '[' . date('H:i:s') . "] 🔓 expired locks removed: {$removed}\n";
                }
            } catch (\Throwable $e) {
                $app->logger()->exception($e);
            }
            flushLiveLogLines($logDir, $logMonth, $logOffset);
        }
    }
}
