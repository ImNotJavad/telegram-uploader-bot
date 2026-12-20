<?php
declare(strict_types=1);

/**
 * Autoloader سبک — uploderbot
 *
 * نگاشت فضای نام‌ها (PSR-4 ساده، بدون Composer):
 *   Uploderbot\           → src/
 *   Uploderbot\Plugins\   → plugins/
 *
 * مثال:  Uploderbot\Core\App            → src/Core/App.php
 *        Uploderbot\Plugins\Sample\Plugin → plugins/Sample/Plugin.php
 */

spl_autoload_register(static function (string $class): void {
    foreach ([
        'Uploderbot\\Plugins\\' => dirname(__DIR__) . '/plugins/',
        'Uploderbot\\'          => __DIR__ . '/',
    ] as $prefix => $baseDir) {
        if (strpos($class, $prefix) !== 0) {
            continue;
        }
        $relative = substr($class, strlen($prefix));
        $file = $baseDir . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});
