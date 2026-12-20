<?php
declare(strict_types=1);

/**
 * اجرای یک آپدیت JSON تکی از stdin یا آرگومان فایل — ابزار دیباگ سریع
 *
 * مثال:
 *   echo '{"update_id":1,"message":{"message_id":1,"from":{"id":2000,"first_name":"تست"},"chat":{"id":2000},"text":"/start"}}' | php -d extension=pdo_sqlite tests/run.php
 */

require __DIR__ . '/Bootstrap/Harness.php';

$reset = in_array('--reset', $argv, true);
if ($reset) {
    harness_reset();
}

$file = null;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg !== '--reset') {
        $file = $arg;
        break;
    }
}
$raw = $file !== null ? (string)file_get_contents($file) : (string)stream_get_contents(STDIN);

$app = harness_boot();
t_clear();

$decoded = json_decode(trim($raw));
if (!is_object($decoded)) {
    fwrite(STDERR, "ورودی JSON نامعتبر است\n");
    exit(1);
}

$app->handleUpdate($decoded);

echo json_encode($GLOBALS['__tg'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
