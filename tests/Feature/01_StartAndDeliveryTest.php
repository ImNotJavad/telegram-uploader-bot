<?php
declare(strict_types=1);

/**
 * تست‌های استارت، آپلود تکی/گروهی، تحویل، لایک، پسورد و قفل‌های پایه
 */

echo "━━━ 1) استارت و ثبت‌نام ━━━\n";
t_clear();
$app->handleUpdate(t_msg($USER, '/start'));
ok(t_hasText('سلام'), 'متن استارت ارسال شد');
ok(t_hasText('عزیز'), 'پلیس‌هولدر {NAME} جایگزین شد');
$row = t_pdo()->query("SELECT * FROM users WHERE user_id={$USER}")->fetch(\PDO::FETCH_ASSOC);
ok($row !== false, 'کاربر در دیتابیس ثبت شد');

echo "━━━ 2) پنل ادمین ━━━\n";
t_clear();
$app->handleUpdate(t_msg($OWNER, '/panel'));
ok(t_hasText('💎 ادمین عزیز'), 'پنل باز شد');

echo "━━━ 3) آپلود تکی ━━━\n";
t_clear();
$app->handleUpdate(t_msg($OWNER, '📤 آپلود رسانه'));
$app->handleUpdate(t_photo($OWNER, 'PHOTO-SINGLE-1'));
$app->handleUpdate(t_msg($OWNER, 'کپشن آزمایشی'));
$code = '';
foreach (t_calls('sendMessage') as $c) {
    if (preg_match('#کد رسانه: <code>([A-Z0-9]{6})</code>#u', (string)($c['params']['text'] ?? ''), $m)) {
        $code = $m[1];
    }
}
ok($code !== '', 'کد رسانه تولید و اعلام شد');
$file = $app->media()->firstByCode($code);
ok($file !== null && $file['caption'] === 'کپشن آزمایشی', 'رسانه با کپشن ثبت شد');
ok($file !== null && (int)$file['downloads'] === 0, 'شمارنده دانلود صفر است');
$row = t_pdo()->query("SELECT step, save FROM users WHERE user_id={$OWNER}")->fetch(\PDO::FETCH_ASSOC);
ok($row['step'] === null && $row['save'] === null, 'step/sale ادمین پس از آپلود ریست شد');
$likeRowId = (int)$file['id'];

echo "━━━ 4) دریافت با لینک dl_ ━━━\n";
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$code}"));
ok(count(t_calls('sendPhoto')) === 1, 'رسانه ارسال شد');
ok((int)$app->media()->firstByCode($code)['downloads'] === 1, 'شمارنده دانلود شد');

echo "━━━ 5) لایک ━━━\n";
t_clear();
$app->handleUpdate(t_cb($USER, "like|{$likeRowId}"));
$row = t_pdo()->query("SELECT likes FROM bundle_items WHERE id={$likeRowId}")->fetch(\PDO::FETCH_ASSOC);
$likeRow = t_pdo()->query("SELECT 1 FROM file_likes WHERE file_id={$likeRowId} AND user_id={$USER}")->fetchColumn();
ok((int)$row['likes'] === 1, 'لایک ثبت شد');
ok($likeRow !== false, 'رکورد لایک در جدول file_likes ثبت شد');
t_clear();
$app->handleUpdate(t_cb($USER, "dislike|{$likeRowId}"));
ok(t_hasText('قبلا به این رسانه واکنش داده اید', 'answerCallbackQuery'), 'لایک تکراری رد شد');
$row = t_pdo()->query("SELECT likes, dislikes FROM bundle_items WHERE id={$likeRowId}")->fetch(\PDO::FETCH_ASSOC);
ok((int)$row['likes'] === 1 && (int)$row['dislikes'] === 0, 'کانترها دست نخورد');

echo "━━━ 6) پسورد ━━━\n";
t_clear();
$app->handleUpdate(t_msg($OWNER, '🔒 تنظیم پسورد'));
$app->handleUpdate(t_msg($OWNER, $code));
$app->handleUpdate(t_msg($OWNER, 'secret1'));
$storedPassword = (string)$app->media()->firstByCode($code)['password'];
ok($storedPassword !== 'secret1' && password_verify('secret1', $storedPassword), 'پسورد به‌صورت هش ذخیره شد');
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$code}"));
ok(t_hasText('لطفا پسورد رسانه را وارد کنید'), 'پیام درخواست پسورد');
$app->handleUpdate(t_msg($USER, 'wrong'));
ok(t_hasText('پسورد اشتباه است'), 'پسورد غلط رد شد');
$app->handleUpdate(t_msg($USER, 'secret1'));
ok(count(t_calls('sendPhoto')) === 1, 'پس از پسورد درست رسانه ارسال شد');

echo "━━━ 7) قفل عضویت ━━━\n";
t_clear();
$app->db()->update('bundles', ['password' => null], ['code' => $code]);
$app->settings()->set(['channels' => '@pubch']);
putenv('TEST_FORCE_LEFT=1');
$app->handleUpdate(t_msg($USER, "/start dl_{$code}"));
ok(t_hasText('لطفا در کانال های پایین عضو شوید'), 'پیام قفل عضویت');
$app->handleUpdate(t_cb($USER, "join|{$code}"));
ok(t_hasText('لطفا در کانال های پایین عضو شوید'), 'کاربر هنوز عضو نیست → هشدار مجدد');
putenv('TEST_FORCE_LEFT');
$app->handleUpdate(t_cb($USER, "join|{$code}"));
ok(count(t_calls('sendPhoto')) === 1, 'پس از عضویت رسانه ارسال شد');
$app->settings()->set(['channels' => null]);

echo "━━━ 8) قفل سین پست ━━━\n";
t_clear();
$app->settings()->set(['seen_active' => 'on', 'seen_channel' => '@seench']);
$app->handleUpdate(t_msg($USER, "/start dl_{$code}"));
ok(t_hasText('به آرامی مشاهده کنید'), 'پیام قفل سین');
$app->handleUpdate(t_msg($USER, '✅ مشاهده کردم'));
ok(t_hasText('تایم شما هنوز کامل نشده است'), 'قبل از پایان تایم رد شد');
t_pdo()->exec("UPDATE users SET save='" . $code . "|" . (time() - 5) . "' WHERE user_id={$USER}");
$app->handleUpdate(t_msg($USER, '✅ مشاهده کردم'));
ok(count(t_calls('sendPhoto')) === 1, 'پس از تایم رسانه ارسال شد');
$app->settings()->set(['seen_active' => 'off']);

echo "━━━ 9) آپلود گروهی ━━━\n";
t_clear();
$app->handleUpdate(t_msg($OWNER, '📂 آپلود گروهی'));
$app->handleUpdate(t_msg($OWNER, 'بسته ویدیوهای جدید'));
$app->handleUpdate(t_photo($OWNER, 'GRP-1'));
$app->handleUpdate(t_photo($OWNER, 'GRP-2'));
$app->handleUpdate(t_msg($OWNER, 'اتمام اپلود'));
$groupCode = '';
foreach (t_calls('sendMessage') as $c) {
    if (preg_match('#کد رسانه: <code>([A-Z0-9]{6})</code>#u', (string)($c['params']['text'] ?? ''), $m)) {
        $groupCode = $m[1];
    }
}
ok($groupCode !== '' && $app->media()->countByCode($groupCode) === 2, 'بسته با دو رسانه ثبت شد');
ok($app->media()->firstByCode($groupCode)['caption'] === 'بسته ویدیوهای جدید', 'کپشن مشترک اعمال شد');

echo "━━━ 10) بسته تک‌فایل رد می‌شود ━━━\n";
t_clear();
$app->handleUpdate(t_msg($OWNER, '📂 آپلود گروهی'));
$app->handleUpdate(t_msg($OWNER, '/skip'));
$app->handleUpdate(t_msg($OWNER, 'اتمام اپلود'));
ok(t_hasText('حداقل دو رسانه'), 'خطای بسته زیر دو فایل');

echo "━━━ 11) ارسال به چنل رسانه ━━━\n";
t_clear();
$app->settings()->set(['media_channel' => '@medch']);
$app->handleUpdate(t_cb($OWNER, "send|{$groupCode}"));
ok(count(t_calls('sendMediaGroup')) === 1, 'آلبوم با یک درخواست به چنل رفت');

echo "━━━ 12) آمار ━━━\n";
t_clear();
$app->handleUpdate(t_msg($OWNER, '📊 آمار ربات'));
ok(t_hasText('آمار ربات شما'), 'متن آمار');
ok(t_hasText('کاربران فعال'), 'بخش فعال‌ها');

