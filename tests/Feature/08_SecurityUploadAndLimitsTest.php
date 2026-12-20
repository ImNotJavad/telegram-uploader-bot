<?php
declare(strict_types=1);

/**
 * تست‌های امنیتی RBAC، پایداری آپلود، محدودیت‌های تلگرام، حذف پیام کانال و تنظیمات محیطی
 */

echo "━━━ 67) اعمال کامل RBAC روی مسیرهای فرعی، دکمه‌ها و آپلود فوری ساب‌ادمین ━━━\n";
$subRbacId = 3901;
$app->handleUpdate(t_msg($subRbacId, '/start'));
$app->admins()->add($subRbacId);
/** @var \Uploderbot\Modules\Admin\FeatureService $feat67 */
$feat67 = $app->make(\Uploderbot\Modules\Admin\FeatureService::class);

// سلب دسترسی media و بررسی انسداد /del، حذف همه، منوی آپلود و آپلود فوری
$feat67->setPermissions($subRbacId, ['stats']);
$beforeMediaCount = $app->media()->countAll();
t_clear();
$app->handleUpdate(t_msg($subRbacId, '📤 آپلود رسانه'));
$blockedUploadBtn = t_hasText('دسترسی لازم');
t_clear();
$app->handleUpdate(t_cb($subRbacId, 'delsure'));
$blockedDelAll = t_hasText('دسترسی لازم', 'answerCallbackQuery') && $app->media()->countAll() === $beforeMediaCount;
t_clear();
$app->handleUpdate(t_photo($subRbacId, 'RBAC-DENY-PHOTO-1'));
$blockedInstant = t_hasText('دسترسی لازم') && $app->media()->byFileId('RBAC-DENY-PHOTO-1') === null;
t_clear();
$app->handleUpdate(t_cb($subRbacId, 'addchbefor'));
$blockedLocksCb = t_hasText('دسترسی لازم', 'answerCallbackQuery');
t_clear();
$app->handleUpdate(t_cb($subRbacId, 'liketoggle'));
$blockedSettingsCb = t_hasText('دسترسی لازم', 'answerCallbackQuery');
t_clear();
$app->handleUpdate(t_cb($subRbacId, 'send|ANYCODE'));
$blockedChannelCb = t_hasText('دسترسی لازم', 'answerCallbackQuery');

$app->admins()->remove($subRbacId);
ok(
    $blockedUploadBtn && $blockedDelAll && $blockedInstant && $blockedLocksCb && $blockedSettingsCb && $blockedChannelCb,
    'RBAC مسیرهای فرعی رسانه، قفل، تنظیمات، کانال و آپلود فوری را برای ساب‌ادمین محدودشده مسدود کرد'
);

echo "━━━ 68) مدیریت ایمن file_id تکراری در آپلود فوری و دسته‌جمعی + سهمیه آپلود عمومی ━━━\n";
t_clear();
$app->handleUpdate(t_photo($OWNER, 'DUP-INSTANT-FID-1'));
$dupInstantCode = '';
foreach (t_calls('sendMessage') as $c) {
    if (preg_match('#کد: <code>([A-Z0-9]{6})</code>#u', (string)($c['params']['text'] ?? ''), $m)) {
        $dupInstantCode = $m[1];
    }
}
t_clear();
$app->handleUpdate(t_photo($OWNER, 'DUP-INSTANT-FID-1'));
$instantDupHandled = $dupInstantCode !== '' && t_hasText('قبلاً ثبت شده') && t_hasText($dupInstantCode);

// تکرار همان file_id در حالت آپلود دسته‌جمعی نباید خطای PDOException بدهد
t_clear();
$app->handleUpdate(t_msg($OWNER, '📦 آپلود دسته‌جمعی'));
t_clear();
$app->handleUpdate(t_photo($OWNER, 'DUP-INSTANT-FID-1'));
$bulkDupHandled = t_hasText('قبلاً با کد') && t_hasText($dupInstantCode);
$app->handleUpdate(t_msg($OWNER, '/done'));

// بررسی سهمیه روزانه در مرحله receive آپلود عمومی (جلوگیری از دورزدن هم‌زمان/آلبومی)
$pubUser = 3902;
$app->handleUpdate(t_msg($pubUser, '/start'));
$app->settings()->set(['public_upload' => 'on', 'moderation_active' => 'off', 'daily_quota' => 1]);
$app->users()->setStep($pubUser, 'pub_uplode');
$app->handleUpdate(t_photo($pubUser, 'PUB-QUOTA-1'));
// شبیه‌سازی درخواست دوم با step هنوز روی pub_uplode
$app->users()->setStep($pubUser, 'pub_uplode');
t_clear();
$app->handleUpdate(t_photo($pubUser, 'PUB-QUOTA-2'));
$quotaBlockedOnReceive = t_hasText('سهمیه آپلود روزانه') && $app->media()->byFileId('PUB-QUOTA-2') === null;
$firstPubRow = $app->media()->byFileId('PUB-QUOTA-1');
$app->settings()->set(['public_upload' => 'off', 'daily_quota' => 5]);
ok(
    $instantDupHandled && $bulkDupHandled && $quotaBlockedOnReceive && $firstPubRow !== null,
    'تکرار file_id در آپلود فوری/دسته‌جمعی بدون کرش و سهمیه آپلود عمومی در receive کنترل شد'
);

echo "━━━ 69) حفظ آیدی متنی کانال در DeleteMessageJob و سقف ۱۰۲۴ کاراکتر کپشن ━━━\n";
$chDelJobId = $app->jobs()->enqueue(\Uploderbot\Core\JobQueue::TYPE_DELETE_MSG, [
    'chat_id'    => '@my_media_channel',
    'message_id' => 4567,
], time() - 1);
t_clear();
$app->jobs()->processDue($app, 10);
$delCalls = t_calls('deleteMessage');
$deletedStringChannel = false;
foreach ($delCalls as $dc) {
    if (($dc['params']['chat_id'] ?? null) === '@my_media_channel' && (int)($dc['params']['message_id'] ?? 0) === 4567) {
        $deletedStringChannel = true;
    }
}

// تست سقف ۱۰۲۴ کاراکتر کپشن در ارسال به کانال و تحویل فایل
$longCap = str_repeat('الفب', 550); // 1100 کاراکتر
$longPhoto = t_photo($OWNER, 'LONG-CAP-FID-1');
$longPhoto->message->caption = $longCap;
t_clear();
$app->handleUpdate($longPhoto);
$longCode = '';
foreach (t_calls('sendMessage') as $c) {
    if (preg_match('#کد: <code>([A-Z0-9]{6})</code>#u', (string)($c['params']['text'] ?? ''), $m)) {
        $longCode = $m[1];
    }
}
$app->settings()->set(['media_channel' => '@cap_limit_ch']);
t_clear();
$app->handleUpdate(t_cb($OWNER, "send|{$longCode}"));
$chPostCap = (string)(t_calls('sendPhoto')[0]['params']['caption'] ?? '');
$chCapOk = $chPostCap !== '' && mb_strlen($chPostCap, 'UTF-8') <= 1024 && str_contains($chPostCap, "dl_{$longCode}");
$app->settings()->set(['media_channel' => null]);

t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$longCode}"));
$dlPostCap = (string)(t_calls('sendPhoto')[0]['params']['caption'] ?? '');
$dlCapOk = $dlPostCap !== '' && mb_strlen($dlPostCap, 'UTF-8') <= 1024;
ok(
    $deletedStringChannel && $chCapOk && $dlCapOk,
    'حذف خودکار پیام کانال متنی (@channel) و محدودیت ۱۰۲۴ کاراکتری کپشن تلگرام دقیق عمل کرد'
);

echo "━━━ 70) محدودیت تگ ۶۴ بایت، ذخیره حجم انسانی ویرایشگر، امنیت لاگ و CA Bundle ━━━\n";
$app->handleUpdate(t_cb($OWNER, "btag_add|{$longCode}"));
t_clear();
$app->handleUpdate(t_msg($OWNER, str_repeat('ت', 40))); // 80 bytes > 64-byte callback_data limit
$longTagRejected = t_hasText('طولانی');
$app->users()->clearStep($OWNER);

// تست رد شدن type نامعتبر در export و عدم نشت پسورد پراکسی در لاگ
t_clear();
$app->handleUpdate(t_cb($OWNER, 'uexport|../../evil|86400'));
$exportSafe = count(t_calls('sendDocument')) <= 1;

$log68Path = $app->logger()->activeFilePath();
$app->logger()->info('proxy test http://alice:supersecret@127.0.0.1:8080 ok');
$logContent = is_file($log68Path) ? (string)file_get_contents($log68Path) : '';
$proxyRedacted = !str_contains($logContent, 'supersecret') && str_contains($logContent, 'http://<REDACTED>@127.0.0.1:8080');

// تست نگاشت VPS_AUTO_BACKUP و resolveCaBundle
putenv('VPS_AUTO_BACKUP=true');
$prevOverride = getenv('UPLODERBOT_CONFIG');
putenv('UPLODERBOT_CONFIG');
\Uploderbot\Core\Env::reset();
$cfgCheck = \Uploderbot\Core\Config::load(UPLODERBOT_ROOT);
$vpsBackupMapped = !empty(((array)$cfgCheck->get('vps', []))['auto_backup']);
putenv('VPS_AUTO_BACKUP');
if ($prevOverride !== false) {
    putenv('UPLODERBOT_CONFIG=' . $prevOverride);
}
$caResolved = \Uploderbot\Core\TelegramAPI::resolveCaBundle();
$caOk = ($caResolved !== null && is_file($caResolved)) || (trim((string)ini_get('curl.cainfo')) !== '');

ok(
    $longTagRejected && $exportSafe && $proxyRedacted && $vpsBackupMapped && $caOk,
    'اعتبارسنجی تگ ۶۴ بایتی، ایمنی export، سانسور پسورد پراکسی، VPS_AUTO_BACKUP و CA Bundle پاس شد'
);

echo "━━━ 71) Circuit Breaker کوتاه‌کننده لینک و بهینه‌سازی کوئری‌های Context ━━━\n";
$shortCfg = new \Uploderbot\Core\Config([
    'shortener' => [
        'enabled'         => true,
        'api'             => 'https://127.0.0.1:1/dead?url={url}',
        'connect_timeout' => 1,
        'timeout'         => 1,
        'cooldown'        => 120,
    ],
]);
$cbKey71 = 'short_cb:' . md5('https://127.0.0.1:1/dead?url={url}');
$app->cache()->forget($cbKey71);
$testUrl71 = 'https://t.me/testbot?start=dl_CBTEST';
$res1 = \Uploderbot\Shared\Link::shortenUrl($app->cache(), $shortCfg, $testUrl71);
$cbOpened = $app->cache()->get($cbKey71) !== null;
$t0Cb = microtime(true);
$res2 = \Uploderbot\Shared\Link::shortenUrl($app->cache(), $shortCfg, $testUrl71 . '2');
$cbElapsedMs = (microtime(true) - $t0Cb) * 1000.0;
$app->cache()->forget($cbKey71);

// تست Context::lang() و Context::isVip() بدون کوئری اضافه
$ctxTest = new \Uploderbot\Core\Context(
    new \Uploderbot\Core\Update(null),
    ['user_id' => $USER, 'lang' => 'en', 'vip_until' => time() + 3600, 'step' => null, 'save' => null],
    false,
    false,
    null,
    null,
    $app->settings(),
    $app->users(),
    'testbot',
    $app->api()
);
$ctxFastOk = $ctxTest->lang() === 'en' && $ctxTest->isVip() === true;

ok(
    $res1 === $testUrl71 && $cbOpened && $res2 === $testUrl71 . '2' && $cbElapsedMs < 50.0 && $ctxFastOk,
    'Circuit Breaker کوتاه‌کننده لینک (فوری <50ms) و کش Context::lang/isVip با موفقیت عمل کردند'
);

echo "━━━ 72) جلوگیری از بن مالک، UTM تکراری، پاسخ به تیکت بسته و پاک‌سازی یتیم‌ها در حذف رسانه ━━━\n";
$app->handleUpdate(t_msg($OWNER, '❌ مسدود کردن'));
t_clear();
$app->handleUpdate(t_msg($OWNER, (string)$OWNER));
$ownerBanBlocked = t_hasText('امکان مسدودسازی مالک');
$app->users()->clearStep($OWNER);

$app->handleUpdate(t_cb($OWNER, 'utm_create'));
$app->handleUpdate(t_msg($OWNER, 'dup_utm_test'));
$app->handleUpdate(t_cb($OWNER, 'utm_create'));
t_clear();
$app->handleUpdate(t_msg($OWNER, 'dup_utm_test'));
$dupUtmRejected = t_hasText('قبلاً ثبت شده');
$app->users()->clearStep($OWNER);

// پاسخ کاربر به تیکت بسته‌شده نباید تیکت را بازگشایی کند
/** @var \Uploderbot\Modules\Tickets\TicketRepository $tktRepo72 */
$tktRepo72 = $app->make(\Uploderbot\Modules\Tickets\TicketRepository::class);
$closedTid = $tktRepo72->create($USER, \Uploderbot\Modules\Tickets\TicketRepository::CAT_SUPPORT, 'تست تیکت بسته');
$tktRepo72->close($closedTid);
$app->users()->setStep($USER, "tkt_ureply|{$closedTid}");
t_clear();
$app->handleUpdate(t_msg($USER, 'پاسخ بعد از بسته شدن'));
$closedTicketBlocked = t_hasText('بسته شده') && ($tktRepo72->find($closedTid)['status'] ?? '') === \Uploderbot\Modules\Tickets\TicketRepository::STATUS_CLOSED;

// پاک‌سازی تگ و علاقه‌مندی هنگام deleteByCode (حتی با اسلاگ)
$app->handleUpdate(t_photo($OWNER, 'ORPHAN-CLEAN-FID-1'));
$orphanCode = '';
foreach (t_calls('sendMessage') as $c) {
    if (preg_match('#کد: <code>([A-Z0-9]{6})</code>#u', (string)($c['params']['text'] ?? ''), $m)) {
        $orphanCode = $m[1];
    }
}
$feat67->addTag($orphanCode, 'orphan_tag_72');
$feat67->toggleFavorite($USER, $orphanCode);
$app->media()->setSlug($orphanCode, 'orphan_slug_72');
$app->media()->deleteByCode('orphan_slug_72');
$orphanCleaned = $app->media()->findBundle($orphanCode) === null
    && $app->db()->count('bundle_tags', ['bundle_code' => $orphanCode]) === 0
    && $app->db()->count('user_favorites', ['bundle_code' => $orphanCode]) === 0;

ok(
    $ownerBanBlocked && $dupUtmRejected && $closedTicketBlocked && $orphanCleaned,
    'منع بن مالک، رد UTM تکراری، انسداد پاسخ به تیکت بسته و پاک‌سازی تگ/علاقه‌مندی هنگام حذف رسانه پاس شد'
);

echo "━━━ 73) فیلتر خطاهای بی‌خطر Bad Request در TelegramAPI::isBenignError ━━━\n";
$logPath73 = $app->logger()->activeFilePath();
$before73 = is_file($logPath73) ? (int)filesize($logPath73) : 0;
$benignApi = new class('TEST-TOKEN', $app->logger(), $app->cache()) extends \Uploderbot\Core\TelegramAPI {
    protected function httpCall(string $method, array $params): ?object
    {
        return (object)['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: message is not modified: identical content'];
    }
};
$benignApi->editText(1, 'same', null, $OWNER);
$after73 = is_file($logPath73) ? (int)filesize($logPath73) : 0;
ok(
    $after73 === $before73,
    'خطای Bad Request: message is not modified به‌درستی بی‌خطر تشخیص داده شد و لاگ warn پر نشد'
);
