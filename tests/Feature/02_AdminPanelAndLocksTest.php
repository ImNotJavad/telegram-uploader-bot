<?php
declare(strict_types=1);

/**
 * تست‌های مسدودسازی، همگانی پایه، ساب‌ادمین، تایمرها، انتی‌اسپم، متادیتا و JSON
 */

echo "━━━ 13) مسدودسازی و آزادسازی ━━━\n";
t_clear();
$app->handleUpdate(t_msg($OWNER, '❌ مسدود کردن'));
$app->handleUpdate(t_msg($OWNER, (string)$USER));
ok(($app->users()->find($USER)['ban'] ?? '') === 'yes', 'کاربر بلاک شد');
t_clear();
$app->handleUpdate(t_msg($USER, 'سلام'));
ok(t_hasText('مسدود شده اید'), 'کاربر بلاک رد شد');
t_clear();
$app->handleUpdate(t_msg($OWNER, '✅ آزادسازی'));
$app->handleUpdate(t_msg($OWNER, (string)$USER));
ok($app->users()->find($USER)['ban'] !== 'yes', 'کاربر آزاد شد');
t_clear();
$app->handleUpdate(t_msg($USER, 'سلام'));
ok(!t_hasText('مسدود شده اید'), 'پس از آزادسازی دسترسی برگشت');

echo "━━━ 14) ارسال همگانی (صف jobs) ━━━\n";
t_clear();
$app->handleUpdate(t_msg($OWNER, '✏️ ارسال به کاربران'));
$app->handleUpdate(t_msg($OWNER, 'پیام همگانی آزمایشی', 555));
$app->handleUpdate(t_msg($OWNER, '/send', 556));
ok($app->jobs()->isRunning('broadcast'), 'کار broadcast در صف است');
ok(t_hasText('در صف ارسال به'), 'پیام ETA');
t_clear();
$processed = $app->jobs()->processDue($app);
ok($processed >= 1, 'کرون کار را پردازش کرد');
ok(count(t_calls('copyMessage')) >= 1, 'پیام همگانی کپی شد');
ok(!$app->jobs()->isRunning('broadcast'), 'کار تمام شد');
ok(t_hasText('به پایان رسید'), 'گزارش پایانی به ادمین');
t_clear();
ok($app->jobs()->processDue($app) === 0, 'کار تکراری پردازش نمی‌شود');

echo "━━━ 15) ساب‌ادمین + گیت مالک ━━━\n";
t_clear();
$app->handleUpdate(t_msg(3000, '/start'));
$app->handleUpdate(t_msg($OWNER, '🧑‍🔧 تنظیمات ادمین'));
$app->handleUpdate(t_cb($OWNER, 'addadmin'));
$app->handleUpdate(t_msg($OWNER, '3000'));
ok($app->admins()->has(3000), 'ساب‌ادمین اضافه شد');
t_clear();
$app->handleUpdate(t_msg(3000, '/panel'));
ok(t_hasText('💎 ادمین عزیز'), 'ساب‌ادمین پنل دارد');
t_clear();
$app->handleUpdate(t_msg(3000, '✏️ ارسال به کاربران'));
ok(t_hasText('فقط مخصوص ادمین‌های اصلی'), 'دکمه مالک‌محور برای ساب‌ادمین رد شد');

echo "━━━ 16) تایمر حذف (jobs) ━━━\n";
t_clear();
$app->settings()->set(['del_mode' => 'delete', 'del_time' => 1]);
$app->handleUpdate(t_msg($USER, "/start dl_{$code}"));
$delJobs = $app->db()->count('jobs', ['type' => 'delete_message', 'status' => 'pending']);
ok($delJobs >= 1, 'کار حذف در صف است');
ok(t_hasText('حذف میشود'), 'هشدار ذخیره پیام');
sleep(2); // صبر تا سررسید کار (due_at = الان + ۱ ثانیه)
$app->jobs()->processDue($app);
ok(count(t_calls('deleteMessage')) >= 1, 'کرون پیام را حذف کرد');

echo "━━━ 17) تایمر ویرایش به اطلاعیه ━━━\n";
t_clear();
$app->settings()->set(['del_mode' => 'edit', 'del_time' => 2]);
$app->handleUpdate(t_msg($USER, "/start dl_{$code}"));
$idxNotice = null;
foreach (t_calls('sendMessage') as $i => $c) {
    if (strpos((string)($c['params']['text'] ?? ''), 'پاک میشود') !== false) {
        $idxNotice = $i;
        break;
    }
}
ok($idxNotice !== null && count(t_calls('sendMessage')) > 0, 'اطلاعیه قبل از رسانه ارسال شد');
sleep(3); // صبر تا سررسید کار
$app->jobs()->processDue($app);
ok(count(t_calls('editMessageText')) >= 1, 'اطلاعیه به متن انقضا ویرایش شد');
$app->settings()->set(['del_mode' => 'off']);

echo "━━━ 18) خاموشی ربات ━━━\n";
t_clear();
$app->settings()->set(['status' => 'off']);
$app->handleUpdate(t_msg($USER, 'سلام'));
ok(t_hasText('ربات فعلا خاموش است'), 'کاربر پیام خاموشی دید');
t_clear();
$app->handleUpdate(t_msg($OWNER, 'سلام'));
ok(!t_hasText('ربات فعلا خاموش است'), 'ادمین مستثناست');
t_clear();
$app->handleUpdate(t_msg($OWNER, '🔺 روشن کردن'));
ok($app->settings()->get('status', 'on') === 'on', 'ربات دوباره روشن شد');

echo "━━━ 19) انتی‌اسپم ━━━\n";
t_clear();
$app->settings()->set(['antispam' => 'on', 'antispam_time' => 10]);
$app->handleUpdate(t_msg($USER, 'پیام اول'));
$flood = (int)($app->users()->find($USER)['flood'] ?? 0);
ok($flood > time() - 30, 'فاصله اسپم در دیتابیس ثبت شد');
$app->handleUpdate(t_msg($USER, 'پیام دوم'));
ok(count(t_calls('sendMessage')) === 0, 'پیام دوم بی‌صدا رد شد');
$app->settings()->set(['antispam' => 'off']);

echo "━━━ 20) بیشترین دانلودی‌ها ━━━\n";
t_clear();
$app->settings()->set(['top_active' => 'on']);
$app->handleUpdate(t_msg($USER, '🌟 بیشترین دانلودی ها 🌟'));
ok(t_hasText('لیست پر دانلود ترین رسانه ها'), 'لیست برترین‌ها');
$app->settings()->set(['top_active' => 'off']);
t_clear();
$app->handleUpdate(t_msg($USER, '🌟 بیشترین دانلودی ها 🌟'));
ok(count(t_calls('sendMessage')) === 0, 'خاموش بودن بخش → بدون پاسخ');

echo "━━━ 21) هشدار لفت ━━━\n";
t_clear();
$app->settings()->set(['left_active' => 'on']);
$app->handleUpdate(t_left($USER));
ok(t_hasText('خارج شده اید'), 'پیام لفت به کاربر');
$app->settings()->set(['left_active' => 'off']);

echo "━━━ 22) toggle متادیتا-محور ━━━\n";
t_clear();
t_pdo()->exec("UPDATE settings SET like_active='off' WHERE id=1");
$app->handleUpdate(t_cb($OWNER, 'liketoggle'));
ok($app->settings()->flag('like_active'), 'liketoggle فعال شد');
$app->handleUpdate(t_cb($OWNER, 'delmode'));
ok($app->settings()->get('del_mode', 'off') === 'delete', 'delmode چرخید به حذف پیام');
$app->settings()->set(['like_active' => 'off', 'del_mode' => 'off']);

echo "━━━ 23) noop و ارتباط با ما ━━━\n";
t_clear();
$app->handleUpdate(t_cb($USER, 'noop'));
ok(count(t_calls('answerCallbackQuery')) === 1, 'noop پاسخ خالی');
$app->settings()->set(['contact_active' => 'on']);
$app->handleUpdate(t_msg($USER, '💬 ارتباط با ما'));
$app->handleUpdate(t_msg($USER, 'سلام پشتیبانی', 777));
ok(count(t_calls('forwardMessage')) >= 1, 'پیام کاربر به ادمین فوروارد شد');
ok(t_hasText('پیام جدید از کاربر'), 'اعلام به ادمین');
$app->settings()->set(['contact_active' => 'off']);

echo "━━━ 24) حذف رسانه تکی ━━━\n";
t_clear();
$app->handleUpdate(t_msg($OWNER, '❌ حذف رسانه'));
$app->handleUpdate(t_cb($OWNER, 'takdelete'));
$app->handleUpdate(t_msg($OWNER, $groupCode));
ok($app->media()->countByCode($groupCode) === 0, 'رسانه گروهی حذف شد');
ok(t_hasText('حذف شد'), 'پیام تایید حذف');

echo "━━━ 25) سقف دانلود و انقضای دانلود ━━━\n";
t_clear();
$app->handleUpdate(t_msg($OWNER, '📤 آپلود رسانه'));
$app->handleUpdate(t_photo($OWNER, 'PHOTO-MAXDL-1'));
$app->handleUpdate(t_msg($OWNER, 'فایل محدود'));
$maxCode = '';
foreach (t_calls('sendMessage') as $c) {
    if (preg_match('#کد رسانه: <code>([A-Z0-9]{6})</code>#u', (string)($c['params']['text'] ?? ''), $m)) {
        $maxCode = $m[1];
    }
}
$app->handleUpdate(t_msg($OWNER, '🔖 محدودیت دانلود'));
$app->handleUpdate(t_msg($OWNER, $maxCode));
$app->handleUpdate(t_msg($OWNER, '-5'));
ok(t_hasText('از اعداد لاتین'), 'عدد منفی برای سقف دانلود رد شد');
$app->handleUpdate(t_msg($OWNER, '1'));
ok((int)$app->media()->firstByCode($maxCode)['max_dl'] === 1, 'سقف دانلود ۱ ثبت شد');
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$maxCode}"));
ok(count(t_calls('sendPhoto')) === 1, 'اولین دانلود در سقف مجاز انجام شد');
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$maxCode}"));
ok(count(t_calls('sendPhoto')) === 0 && t_hasText('محدودیت دانلود این رسانه به پایان رسیده'), 'پس از رسیدن به سقف دانلود رد شد');
// بررسی جلوگیری از دور زدن سقف دانلود از مسیر پسورد
t_pdo()->exec("UPDATE bundles SET downloads = 0, password = 'pw1' WHERE code = '{$maxCode}'");
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$maxCode}"));
t_pdo()->exec("UPDATE bundles SET downloads = 1 WHERE code = '{$maxCode}'");
t_clear();
$app->handleUpdate(t_msg($USER, 'pw1'));
ok(count(t_calls('sendPhoto')) === 0 && t_hasText('محدودیت دانلود این رسانه به پایان رسیده'), 'دور زدن سقف دانلود در مسیر پسورد مسدود شد');

// ذخیره‌سازی شرطی شمارنده، سقف دانلود را در برابر workerهای هم‌زمان حفظ می‌کند.
$app->db()->update('bundles', ['downloads' => 0, 'password' => null], ['code' => $maxCode]);
$firstReservation = $app->media()->reserveDownload($maxCode);
$secondReservation = $app->media()->reserveDownload($maxCode);
ok($firstReservation === 1 && $secondReservation === null, 'رزرو اتمیک دانلود از عبور هم‌زمان از سقف جلوگیری می‌کند');
$app->media()->releaseDownload($maxCode);
ok($app->media()->reserveDownload($maxCode) === 1, 'رزرو ناموفق ارسال قابل آزادسازی است');
$app->media()->releaseDownload($maxCode);
$app->db()->update('bundles', ['password' => password_hash('pw1', PASSWORD_DEFAULT)], ['code' => $maxCode]);

echo "━━━ 26) مسدودسازی وسط مکالمه ━━━\n";
$app->settings()->set(['contact_active' => 'on']);
t_clear();
$app->handleUpdate(t_msg($USER, '💬 ارتباط با ما'));
$app->handleUpdate(t_msg($OWNER, '❌ مسدود کردن'));
$app->handleUpdate(t_msg($OWNER, (string)$USER));
t_clear();
$app->handleUpdate(t_msg($USER, 'پیام حین مسدودیت', 888));
ok(count(t_calls('forwardMessage')) === 0 && t_hasText('مسدود شده اید'), 'کاربر مسدود وسط مکالمه متوقف شد');
$app->handleUpdate(t_msg($OWNER, '✅ آزادسازی'));
$app->handleUpdate(t_msg($OWNER, (string)$USER));
$app->settings()->set(['contact_active' => 'off']);

echo "━━━ 27) پلاگین لغوکننده ━━━\n";
$cancelUpdate = false;
$cancelDelivery = false;
$app->plugins()->on('update.received', static function () use (&$cancelUpdate): bool {
    return $cancelUpdate;
});
$app->plugins()->on('before_delivery', static function () use (&$cancelDelivery): bool {
    return $cancelDelivery;
});
$cancelUpdate = true;
t_clear();
$app->handleUpdate(t_msg($USER, '/start'));
ok(count(t_calls('sendMessage')) === 0, 'هوک update.received پردازش را لغو کرد');
$cancelUpdate = false;
$cancelDelivery = true;
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$code}"));
ok(count(t_calls('sendPhoto')) === 0, 'هوک before_delivery ارسال را لغو کرد');
$cancelDelivery = false;

echo "━━━ 28) گیت /panel، ownerOnly و حذف ساب‌ادمین ━━━\n";
t_clear();
$app->handleUpdate(t_msg($USER, '/panel'));
ok(!t_hasText('💎 ادمین عزیز'), 'کاربر عادی به /panel دسترسی ندارد');
// افزودن دوباره ساب‌ادمین ۳۰۰۰ و تست مسیرهای ownerOnly + حذف با deladmin|
$app->handleUpdate(t_cb($OWNER, 'addadmin'));
$app->handleUpdate(t_msg($OWNER, '3000'));
t_clear();
$app->handleUpdate(t_msg(3000, '🔺 روشن کردن'));
ok(t_hasText('فقط مخصوص ادمین‌های اصلی'), 'دکمه روشن کردن برای ساب‌ادمین مسدود است');
t_clear();
$app->handleUpdate(t_cb($OWNER, 'deladmin|3000'));
ok(t_hasText('آیا از حذف ادمین اطمینان دارید', 'editMessageText'), 'پیشوند deladmin| زیر deladmin گم نشد');
$app->handleUpdate(t_cb($OWNER, 'yesdela|3000'));
ok(!$app->admins()->has(3000), 'ساب‌ادمین با تایید yesdela| حذف شد');

echo "━━━ 29) سلامت ساختار JSON کیبوردهای پنل و آپلود گروهی ━━━\n";
$allPanelKbOk = true;
foreach ([
    \Uploderbot\Modules\Admin\PanelView::delTimer($app->settings()),
    \Uploderbot\Modules\Admin\PanelView::spam($app->settings()),
    \Uploderbot\Modules\Admin\PanelView::top($app->settings()),
    \Uploderbot\Modules\Admin\PanelView::seen($app->settings()),
    \Uploderbot\Modules\Admin\PanelView::contact(true),
    \Uploderbot\Modules\Admin\PanelView::like(true),
] as $kbJson) {
    $decoded = json_decode($kbJson, true);
    foreach ($decoded['inline_keyboard'] ?? [] as $row) {
        foreach ($row as $btn) {
            if (!is_array($btn) || !isset($btn['text'], $btn['callback_data'])) {
                $allPanelKbOk = false;
            }
        }
    }
}
ok($allPanelKbOk, 'دکمه‌های شیشه‌ای شش منوی پنل ساختار آبجکت استاندارد دارند');
t_clear();
$app->handleUpdate(t_msg($OWNER, '📂 آپلود گروهی'));
t_clear();
$app->handleUpdate(t_msg($OWNER, '/skip'));
$grpKbJson = (string)(t_calls('sendMessage')[0]['params']['reply_markup'] ?? '');
$grpKb = json_decode($grpKbJson, true);
$grpKbOk = is_array($grpKb['keyboard'] ?? null) && count($grpKb['keyboard']) === 2 && is_array($grpKb['keyboard'][1][0] ?? null);
ok($grpKbOk, 'کیبورد مرحله آپلود گروهی ساختار ردیف استاندارد دارد');
$app->handleUpdate(t_msg($OWNER, '🔙 بازگشت'));

echo "━━━ 30) Escape HTML و نرمال‌سازی چنل عمومی ━━━\n";
t_clear();
$app->handleUpdate(t_msg(4000, '/start', null, 'Ali <3 & Co'));
ok(t_hasText('Ali &lt;3 &amp; Co'), 'نام کاربر در متن استارت HTML-escape شد');
$app->settings()->set(['contact_active' => 'on']);
t_clear();
$app->handleUpdate(t_msg(4000, '💬 ارتباط با ما', null, 'Ali <3 & Co'));
$app->handleUpdate(t_msg(4000, 'تست پشتیبانی', null, 'Ali <3 & Co'));
ok(t_hasText('Ali &lt;3 &amp; Co'), 'نام کاربر در گزارش پشتیبانی HTML-escape شد');
$app->settings()->set(['contact_active' => 'off']);
ok(\Uploderbot\Shared\Channel::normalizeChannelId('@pubch') === '@pubch', 'نام کاربری چنل عمومی -100 نگرفت');
ok(\Uploderbot\Shared\Channel::normalizeChannelId('123456') === '-100123456', 'آیدی عددی چنل خصوصی نرمال شد');
$origApi = $app->api();
$adminApi = new class('TEST-TOKEN', $app->logger(), $app->cache()) extends TestAPI {
    public function httpCall(string $method, array $params): ?object
    {
        if ($method === 'getChatMember') {
            $GLOBALS['__tg'][] = ['method' => $method, 'params' => $params];
            return (object)['ok' => true, 'result' => (object)['status' => 'administrator']];
        }
        return parent::httpCall($method, $params);
    }
};
$app->setApi($adminApi);
t_clear();
$app->handleUpdate(t_cb($OWNER, 'addchlock'));
$app->handleUpdate(t_msg($OWNER, '@pubch_vip'));
$app->handleUpdate(t_cb($OWNER, 'addchlock'));
$app->handleUpdate(t_msg($OWNER, '@pubch'));
$savedCh = explode('|', (string)$app->settings()->get('channels', ''));
$checkedPubch = false;
foreach (t_calls('getChatMember') as $c) {
    if (($c['params']['chat_id'] ?? '') === '@pubch') {
        $checkedPubch = true;
    }
}
ok($checkedPubch && in_array('@pubch_vip', $savedCh, true) && in_array('@pubch', $savedCh, true), 'چک ادمین چنل عمومی و تکراری بدون باگ انجام شد');
$app->setApi($origApi);
$app->settings()->set(['channels' => null]);

