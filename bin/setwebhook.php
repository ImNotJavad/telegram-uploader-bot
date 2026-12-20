<?php
declare(strict_types=1);

/**
 * تنظیم وب‌هوک تلگرام — uploderbot (نسخه VPS / PHP 8.4+)
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}

$cfg = Uploderbot\Core\Config::load(UPLODERBOT_ROOT);
$key = PHP_SAPI === 'cli' ? ($argv[1] ?? null) : ($_GET['key'] ?? null);
$expectedKey = (string)$cfg->get('install_key', '');
if (PHP_SAPI !== 'cli' && ($expectedKey === '' || $expectedKey === 'CHANGE-ME')) {
    http_response_code(403);
    exit('❌ ابتدا مقدار install_key را در config/app.php یا .env تغییر دهید.');
}
if (!$key || $expectedKey === '' || !hash_equals($expectedKey, (string)$key)) {
    http_response_code(403);
    echo "❌ کلید امنیتی نامعتبر است.\n";
    exit(1);
}

$token = trim((string)$cfg->get('token', ''));
if ($token === '') {
    http_response_code(500);
    echo "❌ مقدار BOT_TOKEN در .env یا config/app.php خالی است.\n";
    exit(1);
}
$proxy = trim((string)$cfg->get('proxy', ''));
$action = (string)(PHP_SAPI === 'cli' ? ($argv[2] ?? 'info') : ($_GET['action'] ?? 'info'));
$secret = substr(hash('sha256', $expectedKey . $token), 0, 24);

/** @param array<string, mixed> $params @return array<string, mixed>|null */
function tgCall(string $token, string $method, array $params = [], string $proxy = ''): ?array
{
    $ch = curl_init("https://api.telegram.org/bot{$token}/{$method}");
    if ($ch === false) {
        return null;
    }
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS     => $params,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    $ca = Uploderbot\Core\TelegramAPI::resolveCaBundle();
    if ($ca !== null) {
        $opts[CURLOPT_CAINFO] = $ca;
    }
    if ($proxy !== '') {
        $opts[CURLOPT_PROXY] = $proxy;
    }
    curl_setopt_array($ch, $opts);
    $res = curl_exec($ch);
    unset($ch);
    if ($res === false) {
        return null;
    }
    $decoded = json_decode((string)$res, true);
    return is_array($decoded) ? $decoded : null;
}

$url = (string)(PHP_SAPI === 'cli' ? ($argv[3] ?? '') : ($_GET['url'] ?? ''));
if ($action === 'set' && $url === '') {
    if (PHP_SAPI === 'cli') {
        echo "استفاده: php bin/setwebhook.php KEY set https://yoursite.com/webhook.php\n";
        exit(1);
    }
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (preg_match('/^(\[[0-9a-fA-F:]+\]|[a-zA-Z0-9.-]+)(:\d{1,5})?$/', $host) !== 1) {
        http_response_code(400);
        exit("Invalid Host header\n");
    }
    $dir = rtrim(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '')), '/\\');
    $url = "{$scheme}://{$host}{$dir}/webhook.php";
}

switch ($action) {
    case 'set':
        $res = tgCall($token, 'setWebhook', [
            'url'                  => $url,
            'secret_token'         => $secret,
            'allowed_updates'      => json_encode(['message', 'edited_message', 'callback_query', 'inline_query', 'chat_member']),
            'drop_pending_updates' => false,
        ], $proxy);
        $ok = !empty($res['ok']);
        echo 'setWebhook: ' . ($ok ? '✅ موفق' : '❌ ' . ($res['description'] ?? 'خطای شبکه')) . "\n";
        echo "URL: {$url}\n";
        exit($ok ? 0 : 1);

    case 'delete':
        $res = tgCall($token, 'deleteWebhook', [], $proxy);
        $ok = !empty($res['ok']);
        echo 'deleteWebhook: ' . ($ok ? '✅ موفق' : '❌ ' . ($res['description'] ?? 'خطای شبکه')) . "\n";
        exit($ok ? 0 : 1);

    case 'info':
    default:
        $res = tgCall($token, 'getWebhookInfo', [], $proxy);
        echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        exit(!empty($res['ok']) ? 0 : 1);
}
