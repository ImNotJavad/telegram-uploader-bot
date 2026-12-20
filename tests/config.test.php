<?php
/**
 * پیکربندی تست — SQLite + توکن ساختگی
 * این فایل با متغیر محیطی UPLODERBOT_CONFIG بارگذاری می‌شود.
 */

$config = [
    'token' => 'TEST-TOKEN',
    'owner' => 1000,
    'admins' => [],

    'database' => [
        'type' => 'sqlite',
        'file' => dirname(__DIR__) . '/storage/tmp/test.db',
    ],

    'install_key' => 'TEST-KEY',
    'log_file'    => 'storage/logs/test/error.log',
    'log_level'   => 'debug',
    'cron_key'    => '',

    'user_buttons' => [
        ['🌟 بیشترین دانلودی ها 🌟'],
    ],



    'shortener' => ['enabled' => false],

    'max_bundle_files' => 20,
    'code_length'      => 6,
    'send_batch'       => 200,

    'expired_text' => "⚠️ این رسانه بعد از مدت زمان تعیین شده حذف شد.\nلطفا رسانه ها را در پیام های ذخیره خود ذخیره کنید.",

    'default_texts' => [
        'start'   => "سلام {NAME} عزیز 👋\n\nبه ربات آپلودر خوش آمدید.\n📅 {DATE} - ⏰ {TIME}\n\n🆔 آیدی شما: {ID}",
        'caption' => '',
        'lefts'   => "❗️ کاربر گرامی شما از کانال ما خارج شده اید.\nبرای دریافت فایل ها باید مجددا عضو کانال شوید.",
        'getfile' => '😍 دریافت فایل 😍',
    ],
];


return $config;
