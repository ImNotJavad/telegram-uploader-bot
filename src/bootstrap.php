<?php
declare(strict_types=1);

/**
 * راه‌اندازی مرکزی برنامه — بارگذاری autoload Composer (یا fallback) و هدایت لاگ خطاهای PHP
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (!defined('UPLODERBOT_ROOT')) {
    define('UPLODERBOT_ROOT', dirname(__DIR__));
}

$defaultLogDir = UPLODERBOT_ROOT . '/storage/logs';
if (!is_dir($defaultLogDir)) {
    @mkdir($defaultLogDir, 0755, true);
}
if (is_dir($defaultLogDir)) {
    ini_set('error_log', $defaultLogDir . '/php-error.log');
}

$composerAutoload = UPLODERBOT_ROOT . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
} else {
    require_once __DIR__ . '/autoload.php';
}
