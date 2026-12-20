<?php
declare(strict_types=1);

/**
 * پیکربندی ربات آپلودر — uploderbot (نسخه VPS)
 */

$__overrideConfig = getenv('UPLODERBOT_CONFIG');
if ($__overrideConfig && is_file($__overrideConfig)) {
    require $__overrideConfig;
    return 1;
}

$config = [

    'token'       => '',
    'owner'       => 0,
    'admins'      => [],
    'install_key' => 'CHANGE-ME',
    'cron_key'    => '',
    'timezone'    => 'Asia/Tehran',

    'database' => [
        'type'     => 'mysql',
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => '',
        'username' => '',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],

    'redis' => [
        'enabled'  => false,
        'host'     => '127.0.0.1',
        'port'     => 6379,
        'password' => '',
        'database' => 0,
    ],

    'vps' => [
        'webhook_queue' => false,
        'auto_backup'   => false,
    ],

    'log_file'  => 'storage/logs/error.log',
    'log_level' => 'info',

    'plugins_disabled' => [],

    'user_buttons' => [
        ['🌟 بیشترین دانلودی ها 🌟'],
    ],

    'shortener' => [
        'enabled'      => true,
        'api'          => 'https://vurl.com/api.php?url={url}',
        // Optional backup endpoint used when primary shortener times out / trips circuit breaker
        'fallback_api' => '',
    ],

    'max_bundle_files' => 20,
    'code_length'      => 6,
    'send_batch'       => 200,
    'broadcast_chunk'  => 10,
    'broadcast_budget' => 20.0,

    'expired_text' => "⚠️ این رسانه بعد از مدت زمان تعیین شده حذف شد.\nلطفا رسانه ها را در پیام های ذخیره خود ذخیره کنید.",

    'default_texts' => [
        'start'   => "سلام {NAME} عزیز 👋\n\nبه ربات آپلودر خوش آمدید.\n📅 {DATE} - ⏰ {TIME}\n\n🆔 آیدی شما: {ID}",
        'caption' => '',
        'lefts'   => "❗️ کاربر گرامی شما از کانال ما خارج شده اید.\nبرای دریافت فایل ها باید مجددا عضو کانال شوید.",
        'getfile' => '😍 دریافت فایل 😍',
    ],
];

return $config;
