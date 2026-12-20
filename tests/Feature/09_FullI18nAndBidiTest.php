<?php
declare(strict_types=1);

/**
 * تست‌های جامع دوزبانه‌سازی ۰ تا ۱۰۰ (FA/EN) و جهت‌دهی دوطرفه RTL/LTR (Unicode Bidi)
 */

use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Modules\User\UserView;
use Uploderbot\Shared\Bidi;
use Uploderbot\Shared\Lang;

echo "━━━ 74) تطابق ۱:۱ فایل‌های زبان (fa/en) و نبود نشت فارسی در کاتالوگ انگلیسی ━━━\n";
$faKeys = Lang::keys('fa');
$enKeys = Lang::keys('en');
$onlyFa = array_diff($faKeys, $enKeys);
$onlyEn = array_diff($enKeys, $faKeys);
$leakedFaInEn = [];
$emptyVals = [];
foreach ($faKeys as $k) {
    $fv = Lang::t($k, 'fa');
    $ev = Lang::t($k, 'en');
    if (trim($fv) === '' || trim($ev) === '') {
        $emptyVals[] = $k;
    }
    // تنها دکمه انتخاب زبان به‌عمد هر دو زبان را نمایش می‌دهد
    if ($k !== 'btn_language' && preg_match('/[\x{0600}-\x{06FF}]/u', $ev) === 1) {
        $leakedFaInEn[] = $k;
    }
}
ok(
    $onlyFa === [] && $onlyEn === [] && $emptyVals === [] && $leakedFaInEn === [] && count($faKeys) >= 300,
    'تطابق کامل ۱:۱ (' . count($faKeys) . ' کلید) بدون کلید خالی یا نشت فارسی در en.php'
);

echo "━━━ 75) موتور جهت‌دهی دوطرفه Bidi (راست‌چین فارسی RLM+LRI و چپ‌چین انگلیسی LRM+RLI) ━━━\n";
$faSample = "🔑 کد رسانه: <code>ABC123</code>\n🔗 https://t.me/bot?start=dl_ABC123\n📣 چنل: @mychannel | فرمان /start\n🗄 آیدی: <code>-1001234567890</code>\n🤖 وضعیت: <code>✅ فعال</code>";
$faFmt = Bidi::formatHtml($faSample, 'fa');
$faLines = explode("\n", $faFmt);
$allFaRtl = true;
foreach ($faLines as $ln) {
    if (trim($ln) !== '' && !str_starts_with($ln, Bidi::RLM)) {
        $allFaRtl = false;
    }
}
$codeCleanCopy = str_contains($faFmt, '<code>ABC123</code>') && !str_contains($faFmt, '<code>' . Bidi::LRI);
$urlIsolated = str_contains($faFmt, Bidi::LRI . 'https://t.me/bot?start=dl_ABC123' . Bidi::PDI);
$negCodeIsolated = str_contains($faFmt, Bidi::LRI . '<code>-1001234567890</code>' . Bidi::PDI);
$persianCodeNotLri = str_contains($faFmt, '<code>✅ فعال</code>') && !str_contains($faFmt, Bidi::LRI . '<code>✅ فعال</code>');

$enSample = "🎬 <b>کپشن فارسی تستی</b>\n🔑 Code: <code>ABC123</code>\n📥 Downloads: 5";
$enFmt = Bidi::formatHtml($enSample, 'en');
$enLines = explode("\n", $enFmt);
$allEnLtr = true;
foreach ($enLines as $ln) {
    if (trim($ln) !== '' && !str_starts_with($ln, Bidi::LRM)) {
        $allEnLtr = false;
    }
}
$persianIsolatedInEn = str_contains($enFmt, Bidi::RLI . 'کپشن فارسی تستی' . Bidi::PDI);
$stripOk = Bidi::strip(Bidi::RLM . '📥 رسانه‌ها' . Bidi::PDI) === '📥 رسانه‌ها';
ok(
    $allFaRtl && $codeCleanCopy && $urlIsolated && $negCodeIsolated && $persianCodeNotLri && $allEnLtr && $persianIsolatedInEn && $stripOk,
    'موتور Bidi خطوط فارسی (RLM+LRI) و انگلیسی (LRM+RLI) را دقیق بدون خراب کردن کپی <code> قالب‌بندی کرد'
);

echo "━━━ 76) تغییر زبان کامل کاربر و ادمین به انگلیسی (۰ تا ۱۰۰ کیبورد، پنل، آمار، آپلود و مدیریت) ━━━\n";
$app->settings()->set([
    'start_text'     => (string)($app->config()->get('default_texts', [])['start'] ?? ''),
    'contact_active' => 'on',
    'top_active'     => 'on',
    'public_upload'  => 'on',
    'inline_active'  => 'on',
    'antispam'       => 'off',
]);

// ۱) سوییچ مالک به انگلیسی و بررسی رفرش فوری کیبورد + جهت LTR
t_clear();
$app->handleUpdate(t_cb($OWNER, 'lang|en'));
$langSwitchedCalls = t_calls('sendMessage');
$lastSwitched = end($langSwitchedCalls);
$swText = (string)($lastSwitched['params']['text'] ?? '');
$swKb = (string)($lastSwitched['params']['reply_markup'] ?? '');
$swOk = str_starts_with($swText, Bidi::LRM)
    && str_contains($swText, 'English')
    && str_contains($swKb, 'Admin Panel')
    && str_contains($swKb, 'Favorites')
    && str_contains($swKb, 'Top Downloads')
    && str_contains($swKb, 'Support & Reports')
    && !str_contains($swKb, 'علاقه‌مندی');

// ۲) /start در حالت انگلیسی باید متن پیش‌فرض انگلیسی + تاریخ میلادی + چپ‌چین بدهد
t_clear();
$app->handleUpdate(t_msg($OWNER, '/start'));
$startCalls = t_calls('sendMessage');
$startText = (string)($startCalls[0]['params']['text'] ?? '');
$startOk = str_starts_with($startText, Bidi::LRM)
    && str_contains($startText, 'Welcome to the Uploader Bot')
    && str_contains($startText, 'Your ID:')
    && str_contains($startText, Bidi::RLI . 'علی' . Bidi::PDI)
    && preg_match('/\d{4}-\d{2}-\d{2}/', $startText) === 1
    && preg_match('/[\x{0600}-\x{06FF}]/u', str_replace('علی', '', $startText)) !== 1;

// ۳) پیمایش کامل پنل مدیریت با دکمه‌های انگلیسی (تضمین ۰ نشت فارسی در هیچ صفحه/پیامی)
$enButtonsToTest = [
    '🎛 Admin Panel',
    '📊 Bot Statistics',
    '📥 Media',
    '🗂 All Media',
    '🔐 Locks',
    '🔐 Force-Join Lock',
    '⚙️ Settings',
    '♻️ Auto-Delete',
    '🛡 Anti-Spam',
    '📑 Ad Settings',
    '📣 Media Channel',
    '📜 List All Channels',
    '📢 Broadcast',
    '👥 Admins',
    '📋 Activity Log',
    '/health',
    '← Back',
];
$enAdminClean = true;
$enFailedBtn = '';
foreach ($enButtonsToTest as $btn) {
    t_clear();
    $app->handleUpdate(t_msg($OWNER, $btn));
    $msgs = t_calls('sendMessage');
    if ($msgs === []) {
        $enAdminClean = false;
        $enFailedBtn = $btn . ' (no reply)';
        break;
    }
    foreach ($msgs as $m) {
        $txt = (string)($m['params']['text'] ?? '');
        $rm = (string)($m['params']['reply_markup'] ?? '');
        if ($txt !== '' && !str_starts_with($txt, Bidi::LRM)) {
            $enAdminClean = false;
            $enFailedBtn = $btn . ' (missing LRM)';
            break 2;
        }
        // هیچ کاراکتر فارسی نباید در پیام یا کیبورد صفحات پنل انگلیسی وجود داشته باشد
        // (جز نام فایل/کپشن ذخیره‌شده از تست‌های قبل در All Media یا Activity Log)
        if ($btn !== '🗂 All Media' && $btn !== '📋 Activity Log') {
            $cleanRm = str_replace('🌐 Language / زبان', '', $rm);
            if (preg_match('/[\x{0600}-\x{06FF}]/u', $txt) === 1 || preg_match('/[\x{0600}-\x{06FF}]/u', $cleanRm) === 1) {
                $enAdminClean = false;
                $enFailedBtn = $btn . ' (Persian leaked)';
                break 2;
            }
        }
    }
}

// ۴) آپلود فوری در حالت انگلیسی و حذف با /del
t_clear();
$docUpd = t_photo($OWNER, 'EN-I18N-PHOTO-1');
$app->handleUpdate($docUpd);
$upEnText = (string)(t_calls('sendMessage')[0]['params']['text'] ?? '');
$upEnKb = (string)(t_calls('sendMessage')[0]['params']['reply_markup'] ?? '');
preg_match('/Code: <code>([A-Z0-9]{6})<\/code>/', $upEnText, $enCodeM);
$enCode = (string)($enCodeM[1] ?? '');
$enUpOk = $enCode !== ''
    && str_starts_with($upEnText, Bidi::LRM)
    && str_contains($upEnText, 'Instant Upload Complete!')
    && str_contains($upEnKb, 'Set Password')
    && preg_match('/[\x{0600}-\x{06FF}]/u', $upEnText . $upEnKb) !== 1;
if ($enCode !== '') {
    t_clear();
    $app->handleUpdate(t_msg($OWNER, "/del {$enCode}"));
    $delEnText = (string)(t_calls('sendMessage')[0]['params']['text'] ?? '');
    $enUpOk = $enUpOk && str_contains($delEnText, 'were deleted') && str_starts_with($delEnText, Bidi::LRM);
}

// ۵) بازگشت به فارسی و بررسی رفرش فوری کیبورد فارسی + جهت RTL
t_clear();
$app->handleUpdate(t_cb($OWNER, 'lang|fa'));
$backFaCalls = t_calls('sendMessage');
$backFaText = (string)($backFaCalls[0]['params']['text'] ?? '');
$backFaKb = (string)($backFaCalls[0]['params']['reply_markup'] ?? '');
$backFaOk = str_starts_with($backFaText, Bidi::RLM)
    && str_contains($backFaText, 'فارسی')
    && str_contains($backFaKb, 'ورود به پنل مدیریت')
    && str_contains($backFaKb, 'علاقه‌مندی‌ها');

// ۶) اعلان بین‌کاربری: کاربر انگلیسی تیکت می‌زند → مالک فارسی اعلان فارسی RTL می‌گیرد؛ مالک پاسخ می‌دهد → کاربر انگلیسی پاسخ انگلیسی LTR می‌گیرد
$enUser = 998811;
$app->cache()->forget('tkt_rl_' . $enUser);
$app->handleUpdate(t_msg($enUser, '/start'));
$app->handleUpdate(t_cb($enUser, 'lang|en'));
t_clear();
$app->handleUpdate(t_msg($enUser, '🎫 Support & Reports'));
$tktMenuTxt = (string)(t_calls('sendMessage')[0]['params']['text'] ?? '');
$tktMenuOk = str_starts_with($tktMenuTxt, Bidi::LRM) && str_contains($tktMenuTxt, 'Support & Reports Center');

t_clear();
$app->handleUpdate(t_cb($enUser, 'tkt_new|support'));
$app->handleUpdate(t_msg($enUser, 'Need help in English'));
$tktCalls = t_calls('sendMessage');
$userConfirm = '';
$adminNotify = '';
foreach ($tktCalls as $c) {
    $cid = (int)($c['params']['chat_id'] ?? 0);
    $txt = (string)($c['params']['text'] ?? '');
    if ($cid === $enUser && str_contains($txt, '#')) {
        $userConfirm = $txt;
    }
    if ($cid === $OWNER && str_contains($txt, 'تیکت جدید')) {
        $adminNotify = $txt;
    }
}
$crossLangOk = $tktMenuOk
    && str_starts_with($userConfirm, Bidi::LRM) && str_contains($userConfirm, 'has been created')
    && str_starts_with($adminNotify, Bidi::RLM) && str_contains($adminNotify, 'تیکت جدید');

ok(
    $swOk && $startOk && $enAdminClean && $enUpOk && $backFaOk && $crossLangOk,
    'کل ربات از ۰ تا ۱۰۰ در هر دو زبان فارسی (RTL) و انگلیسی (LTR) بدون نشت متنی عمل کرد'
    . ($enFailedBtn !== '' ? " [failed: {$enFailedBtn}]" : '')
);
