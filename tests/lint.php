<?php
declare(strict_types=1);

/**
 * بررسی نحوی تمام فایل‌های PHP پروژه و اجرای phpstan در صورت نصب بودن
 */

$root = dirname(__DIR__);
$dirs = ['src', 'bin', 'public', 'config', 'database', 'tests', 'plugins'];
$phpBinary = defined('PHP_BINARY') && PHP_BINARY !== '' ? PHP_BINARY : 'php';

$checked = 0;
$errors = [];

foreach ($dirs as $dir) {
    $fullDir = $root . DIRECTORY_SEPARATOR . $dir;
    if (!is_dir($fullDir)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fullDir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $checked++;
        $out = [];
        $rc = 0;
        exec(escapeshellarg($phpBinary) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $out, $rc);
        if ($rc !== 0) {
            $errors[] = implode("\n", $out);
        }
    }
}

if ($errors !== []) {
    fwrite(STDERR, "❌ خطای نحوی PHP:\n" . implode("\n", $errors) . "\n");
    exit(1);
}

echo "✅ بررسی نحوی {$checked} فایل PHP بدون خطا انجام شد\n";

$phpstanBin = $root . '/vendor/bin/phpstan';
if (is_file($phpstanBin)) {
    $rc = 0;
    passthru(escapeshellarg($phpBinary) . ' ' . escapeshellarg($phpstanBin) . ' analyse --no-progress', $rc);
    if ($rc !== 0) {
        exit($rc);
    }
}
exit(0);
