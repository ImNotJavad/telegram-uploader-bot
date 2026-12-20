<?php
declare(strict_types=1);

/**
 * تست‌های تیکت، گزارش محتوا، گروه لاگ، آپلود عمومی، VIP و آمار بازه‌ای
 */

echo "━━━ 51) سیستم تیکت پشتیبانی و گزارش باگ (کاربر + ادمین) ━━━\n";
$app->settings()->set(['contact_active' => 'on']);
t_clear();
$app->handleUpdate(t_msg($USER, '🎫 پشتیبانی و گزارش'));
ok(t_hasText('مرکز پشتیبانی'), 'منوی تیکت کاربر باز شد');
$app->handleUpdate(t_cb($USER, 'tkt_new|support'));
$app->handleUpdate(t_msg($USER, 'سلام، در دانلود مشکل دارم'));
$tktRow = $app->db()->first('tickets', '*', ['user_id' => $USER, 'ORDER' => ['id' => 'DESC']]);
$tid = (int)($tktRow['id'] ?? 0);
ok($tid > 0 && ($tktRow['status'] ?? '') === 'open', 'تیکت پشتیبانی با شناسه یکتا ثبت شد');
ok(t_hasText("تیکت جدید #{$tid}"), 'اعلان تیکت به ادمین ارسال شد');
t_clear();
$app->handleUpdate(t_cb($USER, 'tkt_new|bug'));
$app->handleUpdate(t_msg($USER, 'باگ تست اسپم'));
ok(t_hasText('۳۰ ثانیه'), 'محدودیت نرخ ساخت تیکت (ضداسپم) فعال است');
$app->cache()->forget('tkt_rl_' . $USER);
t_clear();
$app->handleUpdate(t_msg($OWNER, '🎫 تیکت‌ها'));
ok(t_hasText('تیکت‌های باز'), 'لیست تیکت‌های باز در پنل ادمین نمایش داده شد');
$app->handleUpdate(t_cb($OWNER, "tkt_view|{$tid}"));
ok(t_hasText('سلام، در دانلود مشکل دارم'), 'تاریخچه پیام‌های تیکت قابل مشاهده است');
t_clear();
$app->handleUpdate(t_cb($OWNER, "tkt_reply|{$tid}"));
$app->handleUpdate(t_msg($OWNER, 'مشکل بررسی و حل شد'));
$tktAfterReply = $app->db()->first('tickets', '*', ['id' => $tid]);
ok(($tktAfterReply['status'] ?? '') === 'answered' && t_hasText("پاسخ پشتیبانی (تیکت #{$tid})"), 'پاسخ ادمین ثبت و به کاربر ارسال شد');
t_clear();
$app->handleUpdate(t_cb($USER, "tkt_ureply|{$tid}"));
$app->handleUpdate(t_msg($USER, 'ممنون از پیگیری'));
$tktAfterUserReply = $app->db()->first('tickets', '*', ['id' => $tid]);
ok(($tktAfterUserReply['status'] ?? '') === 'open', 'پاسخ مجدد کاربر وضعیت تیکت را به open برگرداند');
$app->handleUpdate(t_cb($OWNER, "tkt_close|{$tid}"));
$tktClosed = $app->db()->first('tickets', '*', ['id' => $tid]);
ok(($tktClosed['status'] ?? '') === 'closed', 'تیکت با موفقیت بسته شد');
$app->settings()->set(['contact_active' => 'off']);

echo "━━━ 52) گزارش محتوا، گروه لاگ و کانال ذخیره محتوا ━━━\n";
$app->handleUpdate(t_cb($OWNER, 'set_log_group'));
$app->handleUpdate(t_msg($OWNER, 'invalid_group'));
ok(t_hasText('فرمت آیدی نامعتبر'), 'فرمت نامعتبر گروه لاگ رد شد');
$app->handleUpdate(t_msg($OWNER, '-1009876543210'));
ok($app->settings()->get('log_group') === '-1009876543210', 'گروه لاگ تنظیم شد');

$app->handleUpdate(t_cb($OWNER, 'set_storage_ch'));
$app->handleUpdate(t_msg($OWNER, '@storage_backup_ch'));
ok($app->settings()->get('storage_channel') === '@storage_backup_ch', 'کانال ذخیره محتوا تنظیم شد');

t_clear();
$app->handleUpdate(t_msg($OWNER, '📤 آپلود رسانه'));
$app->handleUpdate(t_photo($OWNER, 'PHOTO-STORAGE-1'));
$app->handleUpdate(t_msg($OWNER, 'آپلود با ذخیره و لاگ'));
$stCode = '';
foreach (t_calls('sendMessage') as $c) {
    if (preg_match('#کد رسانه: <code>([A-Z0-9]{6})</code>#u', (string)($c['params']['text'] ?? ''), $m)) {
        $stCode = $m[1];
    }
}
$storageSent = array_filter(t_calls('sendPhoto'), static fn (array $c): bool => ($c['params']['chat_id'] ?? '') === '@storage_backup_ch');
$logSent = array_filter(t_calls('sendMessage'), static fn (array $c): bool => ($c['params']['chat_id'] ?? '') === '-1009876543210');
ok($stCode !== '' && count($storageSent) === 1 && count($logSent) >= 1, 'آپلود خودکار در کانال ذخیره بکاپ و در گروه لاگ ثبت شد');

t_clear();
$app->handleUpdate(t_cb($USER, "report|{$stCode}"));
$app->handleUpdate(t_msg($USER, 'محتوای نامناسب'));
$repLog = array_filter(t_calls('sendMessage'), static fn (array $c): bool => ($c['params']['chat_id'] ?? '') === '-1009876543210' && str_contains((string)($c['params']['text'] ?? ''), 'تیکت جدید'));
ok(count($repLog) === 1, 'گزارش محتوا تیکت ساخت و در گروه لاگ ثبت شد');

$app->handleUpdate(t_cb($OWNER, 'set_storage_ch'));
$app->handleUpdate(t_msg($OWNER, '/clear'));
$app->handleUpdate(t_cb($OWNER, 'set_log_group'));
$app->handleUpdate(t_msg($OWNER, '/clear'));
ok($app->settings()->get('storage_channel') === null && $app->settings()->get('log_group') === null, 'پاک کردن گروه لاگ و کانال ذخیره با /clear انجام شد');

echo "━━━ 53) اعتبارسنجی سخت‌گیرانه، گیت دسترسی و تاب‌آوری بار بالا ━━━\n";
ok(
    \Uploderbot\Shared\Validator::isValidBundleCode('ABC123')
    && !\Uploderbot\Shared\Validator::isValidBundleCode('ab!@#')
    && \Uploderbot\Shared\Validator::normalizeChatTarget('123456789') === '-100123456789'
    && \Uploderbot\Shared\Validator::normalizeChatTarget('bad id!') === null,
    'Validator کد بسته و آیدی چت را با دقت اعتبارسنجی می‌کند'
);
$app->admins()->add(3000);
t_clear();
$app->handleUpdate(t_cb(3000, 'set_log_group'));
ok(t_hasText('فقط مخصوص ادمین‌های اصلی', 'answerCallbackQuery'), 'ساب‌ادمین اجازه تغییر گروه لاگ را ندارد');
$app->admins()->remove(3000);

$app->cache()->forget('cb_rl_' . $USER);
for ($ci = 0; $ci < 30; $ci++) {
    $app->handleUpdate(t_cb($USER, 'lang|fa'));
}
t_clear();
$app->handleUpdate(t_cb($USER, 'lang|fa'));
ok(t_hasText('آهسته‌تر کلیک کنید', 'answerCallbackQuery'), 'محدودیت نرخ کلیک برای کاربر عادی در بار بالا فعال شد');
$app->cache()->forget('cb_rl_' . $USER);

echo "━━━ 54) آپلود عمومی کاربران، سهمیه روزانه و صف تایید (Moderation) ━━━\n";
$app->handleUpdate(t_msg($OWNER, '📤 آپلود عمومی'));
$app->handleUpdate(t_cb($OWNER, 'pub_toggle'));
$app->handleUpdate(t_cb($OWNER, 'mod_toggle'));
$app->settings()->set(['daily_quota' => 1]);
t_clear();
$app->handleUpdate(t_msg($USER, '📤 آپلود فایل'));
$app->handleUpdate(t_photo($USER, 'PUB-PHOTO-1'));
$pubCode = '';
foreach (t_calls('sendMessage') as $c) {
    if (preg_match('#کد <code>([A-Z0-9]{6})</code>#u', (string)($c['params']['text'] ?? ''), $m)) {
        $pubCode = $m[1];
    }
}
ok($pubCode !== '' && ($app->media()->findBundle($pubCode)['status'] ?? '') === 'pending', 'آپلود عمومی کاربر در حالت انتظار تایید ثبت شد');
t_clear();
$app->handleUpdate(t_msg(3300, "/start dl_{$pubCode}"));
ok(t_hasText('در انتظار تایید مدیریت'), 'فایل تاییدنشده برای سایر کاربران مسدود است');
t_clear();
$app->handleUpdate(t_cb($OWNER, "mod_ok|{$pubCode}"));
ok(($app->media()->findBundle($pubCode)['status'] ?? '') === 'approved', 'تایید مدیر وضعیت فایل را به approved تغییر داد');
t_clear();
$app->handleUpdate(t_msg(3300, "/start dl_{$pubCode}"));
ok(count(t_calls('sendPhoto')) === 1, 'پس از تایید مدیر، فایل به کاربر تحویل داده شد');

t_clear();
$app->handleUpdate(t_msg($USER, '📤 آپلود فایل'));
ok(t_hasText('سهمیه آپلود روزانه'), 'سهمیه روزانه کاربر عادی مانع آپلود بیشتر شد');
t_clear();
$app->handleUpdate(t_msg($USER, '📁 فایل‌های من'));
ok(t_hasText($pubCode), 'لیست فایل‌های کاربر کد فایل آپلودشده را نمایش داد');

$app->handleUpdate(t_cb($OWNER, "mod_no|{$pubCode}"));
ok($app->media()->findBundle($pubCode) === null, 'رد فایل توسط مدیر بسته را حذف کرد');
$app->settings()->set(['public_upload' => 'off', 'moderation_active' => 'off', 'daily_quota' => 5]);

echo "━━━ 55) اشتراک ویژه (VIP) و عبور از قفل‌ها و تبلیغات ━━━\n";
$app->handleUpdate(t_msg($OWNER, '💎 مدیریت VIP'));
$app->handleUpdate(t_cb($OWNER, 'vip_add_ask'));
$app->handleUpdate(t_msg($OWNER, "{$USER} 30"));
ok($app->users()->isVip($USER), 'اشتراک ۳۰ روزه VIP برای کاربر فعال شد');

$app->settings()->set(['channels' => '@vip_lock_ch', 'ref_lock_min' => 5, 'ad_active' => 'on', 'ad_text' => 'تبلیغ تستی']);
putenv('TEST_FORCE_LEFT=1');
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$stCode}"));
ok(count(t_calls('sendPhoto')) === 1 && !t_hasText('تبلیغ تستی'), 'کاربر VIP بدون قفل عضویت، قفل رفرال و تبلیغ فایل را دریافت کرد');
putenv('TEST_FORCE_LEFT');
$app->settings()->set(['channels' => null, 'ref_lock_min' => 0, 'ad_active' => 'off', 'ad_text' => null]);
$app->users()->setVipDays($USER, 0);
ok(!$app->users()->isVip($USER), 'لغو اشتراک VIP با 0 روز انجام شد');

echo "━━━ 56) آمار فعالیت بازه‌ای کاربران و خروجی لیست‌ها ━━━\n";
t_clear();
$app->handleUpdate(t_msg($OWNER, '📊 آمار ربات'));
$statsCall = t_calls('sendMessage')[0] ?? [];
$statsKb = json_encode($statsCall['params']['reply_markup'] ?? '', JSON_UNESCAPED_UNICODE);
ok(t_hasText('کاربران') && str_contains($statsKb, '۲۴ ساعت'), 'صفحه آمار با دکمه‌های بازه زمانی باز شد');

t_clear();
$app->handleUpdate(t_cb($OWNER, 'stats_win|86400'));
ok(t_hasText('آمار فعالیت') && t_hasText('۲۴ ساعت گذشته'), 'گزارش آمار بازه ۲۴ ساعت با درصد رشد نمایش داده شد');

t_clear();
$app->handleUpdate(t_cb($OWNER, 'stats_custom'));
$app->handleUpdate(t_msg($OWNER, '12h'));
ok(t_hasText('12 ساعت گذشته') && t_hasText('کاربران فعال'), 'آمار بازه کاستوم 12h محاسبه و نمایش داده شد');

foreach (['active', 'inactive', 'banned', 'blocked', 'left', 'top_dl', 'top_up'] as $listType) {
    t_clear();
    $app->handleUpdate(t_cb($OWNER, "ulist|{$listType}|86400"));
    ok(count(t_calls('editMessageText')) >= 1 || count(t_calls('sendMessage')) >= 1, "لیست کاربران ({$listType}) نمایش داده شد");
}

t_clear();
$app->handleUpdate(t_cb($OWNER, 'uexport|active|86400'));
ok(count(t_calls('sendDocument')) === 1, 'خروجی فایل .txt لیست کاربران فعال ارسال شد');

echo "━━━ 57) ردیابی کاربران لفت‌داده و مسدودکننده ربات ━━━\n";
$app->handleUpdate(t_left($USER));
$uRow = $app->users()->find($USER);
ok((int)($uRow['left_at'] ?? 0) > 0, 'رویداد left در chat_member زمان لفت کاربر را ثبت کرد');

$app->users()->ensure(9901, 'بلاکر', 'blocker9901');
$app->users()->markBlocked([9901]);
t_clear();
$app->handleUpdate(t_cb($OWNER, 'ulist|blocked|86400'));
ok(t_hasText('9901'), 'لیست مسدودکنندگان ربات کاربر بلاک‌شده را نمایش داد');

