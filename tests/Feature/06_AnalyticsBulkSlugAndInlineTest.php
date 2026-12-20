<?php
declare(strict_types=1);

/**
 * تست‌های آپلود دسته‌جمعی، فوری، ارسال هدفمند، اسلاگ، پست‌ساز و اینلاین
 */

echo "━━━ 58) آپلود دسته‌جمعی، آپلود فوری ادمین، /del و قفل فورواردی ━━━\n";
$app->handleUpdate(t_msg($OWNER, '📦 آپلود دسته‌جمعی'));
t_clear();
$app->handleUpdate(t_photo($OWNER, 'BULK-P1'));
ok(t_hasText('فایل شماره') && t_hasText('dl_'), 'اولین فایل آپلود دسته‌جمعی لینک مجزا گرفت');
$app->handleUpdate(t_photo($OWNER, 'BULK-P2'));
t_clear();
$app->handleUpdate(t_msg($OWNER, '/done'));
$doneText = '';
foreach (t_calls('sendMessage') as $c) {
    $doneText .= (string)($c['params']['text'] ?? '') . "\n";
}
preg_match_all('/dl_([A-Za-z0-9]+)/', $doneText, $bm);
ok(count($bm[1] ?? []) === 2 && $bm[1][0] !== $bm[1][1], 'پایان آپلود دسته‌جمعی با /done دو لینک مجزا تحویل داد');

$app->settings()->set(['storage_channel' => '-100777888']);
t_clear();
$app->handleUpdate(t_photo($OWNER, 'INSTANT-P1'));
$instText = (string)(t_calls('sendMessage')[0]['params']['text'] ?? '');
preg_match('/dl_([A-Za-z0-9]+)/', $instText, $im);
$instCode = $im[1] ?? '';
ok($instCode !== '' && t_hasText('/del ' . $instCode), 'آپلود فوری ادمین بدون ورود به منو کد و لینک ساخت');
$instItem = $app->media()->firstByCode($instCode);
ok((int)($instItem['storage_msg_id'] ?? 0) > 0, 'آیدی پیام بکاپ در کانال ذخیره برای رسانه ثبت شد');

t_clear();
$app->handleUpdate(t_msg($OWNER, "/del {$instCode}"));
$delStorageCalled = false;
foreach (t_calls('deleteMessage') as $dc) {
    if ((string)($dc['params']['chat_id'] ?? '') === '-100777888') {
        $delStorageCalled = true;
    }
}
ok($app->media()->findBundle($instCode) === null && $delStorageCalled, 'فرمان /del هم بسته و هم پیام کانال ذخیره را حذف کرد');
$app->settings()->set(['storage_channel' => null]);

$app->handleUpdate(t_cb($OWNER, 'addchlock'));
$fwdUpd = (object)[
    'update_id' => ++$GLOBALS['__msg_id'],
    'message' => (object)[
        'message_id' => $GLOBALS['__msg_id'],
        'from' => (object)['id' => $OWNER, 'first_name' => 'Owner'],
        'chat' => (object)['id' => $OWNER],
        'text' => '',
        'forward_from_chat' => (object)['id' => -100555666, 'type' => 'channel', 'username' => 'fwd_lock_ch'],
    ],
];
t_clear();
$app->handleUpdate($fwdUpd);
$lockSvc = $app->make(\Uploderbot\Modules\Locks\LockService::class);
ok(in_array('@fwd_lock_ch', $lockSvc->lockedChannels(), true), 'ثبت قفل عضویت اجباری با فوروارد پیام کانال انجام شد');
$app->settings()->set(['channels' => null]);

echo "━━━ 59) اتمیسیتی کش، Fail-Safe قفل کانال و پایش Watchdog ━━━\n";
$inc1 = $app->cache()->increment('rl_atomic_test', 60);
$inc2 = $app->cache()->increment('rl_atomic_test', 60);
ok($inc1 === 1 && $inc2 === 2, 'متد Cache::increment روی دیتابیس به‌صورت اتمیک کار می‌کند');

$app->settings()->set(['channels' => '@ok_ch|@dead_ch']);
$origApiBadCh = $app->api();
$badChApi = new class('TEST-TOKEN', $app->logger(), $app->cache()) extends TestAPI {
    public function httpCall(string $method, array $params): ?object
    {
        if ($method === 'getChatMember' && ($params['chat_id'] ?? '') === '@dead_ch') {
            $GLOBALS['__tg'][] = ['method' => $method, 'params' => $params];
            return (object)['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot was kicked from channel'];
        }
        return parent::httpCall($method, $params);
    }
};
$app->setApi($badChApi);
t_clear();
$okWithDead = \Uploderbot\Shared\Channel::joinOk($badChApi, $app->settings(), $USER, $app->cache());
ok($okWithDead && t_hasText('هشدار قفل عضویت'), 'کانال خراب (403) ربات را قفل نکرد و به مالک هشدار داد');
$app->setApi($origApiBadCh);
$app->settings()->set(['channels' => null]);
$app->cache()->deleteByPrefix('join_ok:');
$app->cache()->deleteByPrefix('ch_err_alert:');

t_pdo()->exec("UPDATE jobs SET status='failed' WHERE id IN (SELECT id FROM jobs LIMIT 1)");
$statsSvc = $app->make(\Uploderbot\Modules\Analytics\StatsService::class);
$app->cache()->forget('wd_alert:jobs_failed');
$wdAlerts = $statsSvc->watchdogAlerts(UPLODERBOT_ROOT);
ok(count($wdAlerts) >= 1 && str_contains($wdAlerts[0], 'هشدار صف کارها'), 'سیستم Watchdog جاب failed را شناسایی و هشدار تولید کرد');
$realBlocked = (int)t_pdo()->query('SELECT COUNT(*) FROM users WHERE is_blocked = 1')->fetchColumn();
ok($realBlocked >= 2 && $statsSvc->summary()['blocked'] === $realBlocked, 'خلاصه آمار تعداد blocked واقعی را از users.is_blocked می‌خواند');

echo "━━━ 60) ارسال هدفمند از لیست آمار (bc_seg) ━━━\n";
t_clear();
$app->handleUpdate(t_cb($OWNER, 'ulist|active|86400'));
$ulistMarkup = json_encode(t_calls('sendMessage')[0]['params']['reply_markup'] ?? '', JSON_UNESCAPED_UNICODE);
ok(str_contains($ulistMarkup, 'bc_seg|active|86400'), 'دکمه ارسال پیام هدفمند در لیست کاربران نمایش داده شد');

$app->handleUpdate(t_cb($OWNER, 'bc_seg|active|86400'));
t_clear();
$app->handleUpdate(t_msg($OWNER, 'پیام بازگشت ویژه'));
ok(t_hasText('در صف ارسال به'), 'ارسال هدفمند دسته فعال‌ها در صف ثبت شد');
t_clear();
while ($segJob = $app->jobs()->findPending(\Uploderbot\Core\JobQueue::TYPE_BROADCAST)) {
    t_pdo()->exec('UPDATE jobs SET due_at = ' . (time() - 1) . ' WHERE id = ' . (int)$segJob['id']);
    $app->jobs()->processDue($app);
}
$app->settings()->load(true);
ok(count(t_calls('copyMessage')) >= 1 && $statsSvc->summary()['blocked'] === $realBlocked, 'ارسال هدفمند اجرا شد و آمار blocked سراسری حفظ ماند');

echo "━━━ 61) پاک‌سازی کپشن، تشخیص فایل تکراری و اسلاگ اختصاصی ━━━\n";
$app->handleUpdate(t_msg($OWNER, '🧹 پاک‌سازی کپشن'));
ok($app->settings()->flag('caption_clean'), 'گزینه پاک‌سازی کپشن روشن شد');

$app->handleUpdate(t_msg($OWNER, '📤 آپلود رسانه'));
$uniqPhoto1 = (object)[
    'update_id' => ++$GLOBALS['__msg_id'],
    'message' => (object)[
        'message_id' => $GLOBALS['__msg_id'],
        'from' => (object)['id' => $OWNER, 'first_name' => 'Owner'],
        'chat' => (object)['id' => $OWNER],
        'photo' => [(object)['file_id' => 'UNIQ-FID-1', 'file_unique_id' => 'SHARED-UID-77', 'file_size' => 54321]],
    ],
];
$app->handleUpdate($uniqPhoto1);
t_clear();
$app->handleUpdate(t_msg($OWNER, 'فایل تست @spamchannel https://t.me/badlink نوع:{TYPE}'));
$upTxt = (string)(t_calls('sendMessage')[1]['params']['text'] ?? (t_calls('sendMessage')[0]['params']['text'] ?? ''));
preg_match('/dl_([A-Za-z0-9]+)/', $upTxt, $slugM);
$slugCode = $slugM[1] ?? '';
$storedCap = (string)($app->media()->firstByCode($slugCode)['caption'] ?? '');
ok(!str_contains($storedCap, '@spamchannel') && !str_contains($storedCap, 't.me/badlink'), 'پاک‌سازی کپشن لینک و منشن تبلیغاتی را حذف کرد');

$uniqPhoto2 = (object)[
    'update_id' => ++$GLOBALS['__msg_id'],
    'message' => (object)[
        'message_id' => $GLOBALS['__msg_id'],
        'from' => (object)['id' => $OWNER, 'first_name' => 'Owner'],
        'chat' => (object)['id' => $OWNER],
        'photo' => [(object)['file_id' => 'UNIQ-FID-2', 'file_unique_id' => 'SHARED-UID-77', 'file_size' => 54321]],
    ],
];
t_clear();
$app->handleUpdate($uniqPhoto2);
ok(t_hasText($slugCode) && t_hasText('فایل مشابه قبلاً'), 'تشخیص فایل تکراری بر اساس file_unique_id کد قبلی را نمایش داد');

$app->handleUpdate(t_cb($OWNER, "setslug|{$slugCode}"));
t_clear();
$app->handleUpdate(t_msg($OWNER, 'photoshop_2026'));
ok(t_hasText('photoshop_2026') && ($app->media()->findBundle('photoshop_2026')['code'] ?? '') === $slugCode, 'اسلاگ اختصاصی روی بسته ثبت و در دیتابیس ذخیره شد');

t_clear();
$app->handleUpdate(t_msg($USER, '/start dl_photoshop_2026'));
$dlPhoto = t_calls('sendPhoto')[0] ?? [];
ok(($dlPhoto['params']['photo'] ?? '') === 'UNIQ-FID-1' && str_contains((string)($dlPhoto['params']['caption'] ?? ''), 'عکس'), 'دریافت با اسلاگ اختصاصی و جایگذاری متغیر {TYPE} انجام شد');
$app->handleUpdate(t_msg($OWNER, '🧹 پاک‌سازی کپشن'));

echo "━━━ 62) پست‌ساز پیشرفته کانال (دکمه دلخواه، حذف خودکار و زمان‌بندی شمسی) ━━━\n";
$app->settings()->set(['media_channel' => '@adv_media_ch']);
t_clear();
$app->handleUpdate(t_cb($OWNER, "advsend|{$slugCode}"));
ok(t_hasText('پست‌ساز پیشرفته'), 'منوی پست‌ساز پیشرفته کانال باز شد');

$app->handleUpdate(t_cb($OWNER, "advbtn|{$slugCode}"));
$app->handleUpdate(t_msg($OWNER, 'کانال رسمی | https://t.me/official_ch'));
$app->handleUpdate(t_cb($OWNER, "advautodel|{$slugCode}"));
t_clear();
$app->handleUpdate(t_cb($OWNER, "advgo|{$slugCode}"));
$chPost = t_calls('sendPhoto')[0] ?? [];
$chMarkup = (string)($chPost['params']['reply_markup'] ?? '');
$delJobsCount = (int)t_pdo()->query("SELECT COUNT(*) FROM jobs WHERE type='delete_message' AND status='pending'")->fetchColumn();
ok(str_contains($chMarkup, 'کانال رسمی') && $delJobsCount >= 1, 'پست پیشرفته با دکمه سفارشی و تایمر حذف خودکار در کانال منتشر شد');

$app->handleUpdate(t_cb($OWNER, "advsched|{$slugCode}"));
t_clear();
$app->handleUpdate(t_msg($OWNER, '1410/01/15 12:30'));
ok(t_hasText('زمان‌بندی شد') && $app->jobs()->isRunning(\Uploderbot\Core\JobQueue::TYPE_SCHED_CHANNEL), 'زمان‌بندی انتشار تاریخ شمسی در صف کارها ثبت شد');
$app->settings()->set(['media_channel' => null]);

echo "━━━ 63) جستجوی اینلاین با فیلتر نوع (#photo) و صفحه‌بندی (next_offset) ━━━\n";
$app->settings()->set(['inline_active' => 'on']);
t_clear();
$iqPhoto = (object)[
    'update_id' => ++$GLOBALS['__msg_id'],
    'inline_query' => (object)[
        'id' => 'iq_filter',
        'from' => (object)['id' => $OWNER, 'first_name' => 'Owner'],
        'query' => '#photo',
        'offset' => '0',
    ],
];
$app->handleUpdate($iqPhoto);
$iqCall = t_calls('answerInlineQuery')[0] ?? [];
$iqRes = (string)($iqCall['params']['results'] ?? '');
ok(str_contains($iqRes, $slugCode), 'جستجوی اینلاین با فیلتر #photo نتایج عکس را برگرداند');

// بررسی صفحه‌بندی next_offset وقتی بیش از 20 بسته وجود دارد
for ($k = 1; $k <= 22; $k++) {
    $app->media()->create([
        'code' => 'PG' . $k,
        'file_id' => 'PG-FID-' . $k,
        'type' => 'photo',
        'size' => '1 KB',
        'created' => '2026-12-02',
    ]);
}
t_clear();
$iqPage0 = (object)[
    'update_id' => ++$GLOBALS['__msg_id'],
    'inline_query' => (object)[
        'id' => 'iq_p0',
        'from' => (object)['id' => $OWNER, 'first_name' => 'Owner'],
        'query' => '',
        'offset' => '0',
    ],
];
$app->handleUpdate($iqPage0);
$p0Call = t_calls('answerInlineQuery')[0] ?? [];
ok(($p0Call['params']['next_offset'] ?? '') === '20', 'صفحه‌بندی اینلاین مقدار next_offset=20 را برگرداند');

