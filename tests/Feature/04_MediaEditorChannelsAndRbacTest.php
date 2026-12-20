<?php
declare(strict_types=1);

/**
 * تست‌های پاسخ تک‌کلیکی، تبلیغات، قفل موقت، health/backup، RBAC و i18n
 */

echo "━━━ 41) پاسخ تک‌کلیکی به پیام پشتیبانی (reply|USER_ID) ━━━\n";
$app->settings()->set(['contact_active' => 'on']);
t_clear();
$app->handleUpdate(t_msg($USER, '💬 ارتباط با ما'));
$app->handleUpdate(t_msg($USER, 'سوال درباره فایل'));
$hasReplyBtn = false;
foreach (t_calls('sendMessage') as $c) {
    $rm = (string)($c['params']['reply_markup'] ?? '');
    if (str_contains($rm, "reply|{$USER}")) {
        $hasReplyBtn = true;
    }
}
t_clear();
$app->handleUpdate(t_cb($OWNER, "reply|{$USER}"));
$app->handleUpdate(t_msg($OWNER, 'پاسخ ادمین به تیکت'));
$copiedToUser = false;
foreach (t_calls('copyMessage') as $c) {
    if ((int)($c['params']['chat_id'] ?? 0) === $USER) {
        $copiedToUser = true;
    }
}
ok($hasReplyBtn && $copiedToUser && t_hasText('ارسال شد'), 'دکمه reply| در تیکت پشتیبانی پیام پاسخ را مستقیم به کاربر ارسال کرد');
$app->settings()->set(['contact_active' => 'off']);

echo "━━━ 42) تبلیغ رسانه‌ای، جایگاه قبل/بعد و متن خاموشی اختصاصی ━━━\n";
$app->handleUpdate(t_msg($OWNER, '📝 تنظیم بنر'));
$app->handleUpdate(t_photo($OWNER, 'AD-PHOTO-1', 701));
$app->handleUpdate(t_msg($OWNER, '✅ فعال کردن تبلیغ'));
$app->handleUpdate(t_cb($OWNER, 'adpos')); // after -> before
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$maxBCode}"));
$callsOrder = array_map(static fn (array $c): string => $c['method'], t_calls());
$copyIdx = array_search('copyMessage', $callsOrder, true);
$photoIdx = array_search('sendPhoto', $callsOrder, true);
ok(
    $copyIdx !== false && $photoIdx !== false && $copyIdx < $photoIdx,
    'تبلیغ رسانه‌ای در حالت «قبل از فایل» پیش از رسانه کپی شد'
);
$app->handleUpdate(t_cb($OWNER, 'adpos')); // before -> after
$app->handleUpdate(t_msg($OWNER, '🗑 حذف تبلیغ'));

$app->handleUpdate(t_msg($OWNER, '🔕 تنظیم متن خاموشی'));
$app->handleUpdate(t_msg($OWNER, 'در حال بروزرسانی سرور'));
$app->handleUpdate(t_msg($OWNER, '🔻 خاموش کردن'));
t_clear();
$app->handleUpdate(t_msg($USER, '/start'));
$gotCustomOffline = t_hasText('در حال بروزرسانی سرور');
$app->handleUpdate(t_msg($OWNER, '🔺 روشن کردن'));
$app->settings()->set(['offline_text' => null]);
ok($gotCustomOffline, 'متن خاموشی اختصاصی در زمان خاموش‌بودن ربات ارسال شد');

echo "━━━ 43) ویرایش کپشن بسته، متغیر {DOWNLOADS} و انقضای زمانی لینک ━━━\n";
t_clear();
$app->handleUpdate(t_cb($OWNER, "editcap|{$maxBCode}"));
$app->handleUpdate(t_msg($OWNER, 'تست دانلود: {DOWNLOADS}'));
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$maxBCode}"));
$deliveredCap = (string)(t_calls('sendPhoto')[0]['params']['caption'] ?? '');
$app->handleUpdate(t_cb($OWNER, "setexp|{$maxBCode}"));
$app->handleUpdate(t_msg($OWNER, '2'));
$expRow = $app->media()->firstByCode($maxBCode);
$hasFutureExp = (int)($expRow['expires_at'] ?? 0) > time();
$app->media()->updateByCode($maxBCode, ['expires_at' => time() - 5]);
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$maxBCode}"));
$expiredDenied = count(t_calls('sendPhoto')) === 0 && t_hasText('مهلت دریافت این رسانه به پایان رسیده');
$app->media()->updateByCode($maxBCode, ['expires_at' => null]);
ok(
    str_contains($deliveredCap, 'تست دانلود:') && !str_contains($deliveredCap, '{DOWNLOADS}') && $hasFutureExp && $expiredDenied,
    'ویرایش کپشن، متغیر {DOWNLOADS} و انقضای زمانی بسته به‌درستی عمل کردند'
);

echo "━━━ 44) قفل عضویت موقت زمانی و هدف ممبر + انقضای خودکار ━━━\n";
$origApiLock = $app->api();
$app->setApi(new class('TEST-TOKEN', $app->logger(), $app->cache()) extends TestAPI {
    #[\Override]
    public function httpCall(string $method, array $params): ?object
    {
        if ($method === 'getChatMember') {
            $GLOBALS['__tg'][] = ['method' => $method, 'params' => $params];
            return (object)['ok' => true, 'result' => (object)['status' => 'administrator']];
        }
        return parent::httpCall($method, $params);
    }
});
$app->handleUpdate(t_cb($OWNER, 'addtimedlock'));
$app->handleUpdate(t_msg($OWNER, '@pub_timed_ch'));
$app->handleUpdate(t_msg($OWNER, '2'));
$app->db()->update('lock_rules', ['expires_at' => time() - 10], ['channel' => '@pub_timed_ch']);

putenv('TEST_MEMBER_COUNT=100');
$app->handleUpdate(t_cb($OWNER, 'addmemberlock'));
$app->handleUpdate(t_msg($OWNER, '@pub_goal_ch'));
$app->handleUpdate(t_msg($OWNER, '50'));
putenv('TEST_MEMBER_COUNT=150');

/** @var \Uploderbot\Modules\Locks\LockService $lockSvc */
$lockSvc = $app->make(\Uploderbot\Modules\Locks\LockService::class);
t_clear();
$removedCount = $lockSvc->processExpiredLocks();
$app->setApi($origApiLock);
putenv('TEST_MEMBER_COUNT');
ok(
    $removedCount === 2 && $lockSvc->lockedChannels() === [] && $app->lockRules()->all() === [],
    'قفل موقت زمانی و هدف ممبر پس از اتمام خودکار حذف و اطلاع‌رسانی شدند'
);

echo "━━━ 45) جستجوی اینلاین امن ادمین و آنتی‌اسپم تشدیدی پلکانی ━━━\n";
$app->settings()->set(['inline_active' => 'on']);
t_clear();
$app->handleUpdate(t_inline($USER, $multiCode));
$userInlineRes = json_decode((string)(t_calls('answerInlineQuery')[0]['params']['results'] ?? '[]'), true);
t_clear();
$app->handleUpdate(t_inline($OWNER, $multiCode));
$adminInlineRes = json_decode((string)(t_calls('answerInlineQuery')[0]['params']['results'] ?? '[]'), true);
ok(
    $userInlineRes === [] && count($adminInlineRes) >= 1 && ($adminInlineRes[0]['id'] ?? '') === $multiCode,
    'جستجوی اینلاین فقط برای ادمین نتایج امن بدون نشت توکن برگرداند'
);
$app->settings()->set(['inline_active' => 'off']);

$spamUid = 6500;
$app->settings()->set(['antispam' => 'on', 'antispam_time' => 60]);
$app->cache()->forget("spam_hits:{$spamUid}");
$app->cache()->forget("spam_mute:{$spamUid}");
$app->cache()->forget("spam_strikes:{$spamUid}");
$app->handleUpdate(t_msg($spamUid, '/start')); // ثبت کاربر و ست تایمر
t_clear();
for ($hit = 1; $hit <= 5; $hit++) {
    $app->handleUpdate(t_msg($spamUid, "spam {$hit}"));
}
$gotMuted = t_hasText('به مدت ۵ دقیقه محدود شدید');
$app->cache()->forget("spam_mute:{$spamUid}");
t_clear();
for ($hit = 6; $hit <= 10; $hit++) {
    $app->handleUpdate(t_msg($spamUid, "spam {$hit}"));
}
$spamUserRow = $app->users()->find($spamUid);
$gotAutoBanned = ($spamUserRow['ban'] ?? null) === 'yes' && t_hasText('مسدود شد');
$app->users()->setBan($spamUid, null);
$app->users()->setFlood($spamUid, 0);
$app->settings()->set(['antispam' => 'off']);
ok($gotMuted && $gotAutoBanned, 'آنتی‌اسپم تشدیدی پس از تکرار اسپم کاربر را محدود و سپس مسدود کرد');

echo "━━━ 46) فرمان /health، BackupJob (/backup) و مایگریشن ۵ ━━━\n";
$app->cache()->set('worker:heartbeat', (string)time(), 300);
t_clear();
$app->handleUpdate(t_msg($OWNER, '/health'));
$gotHealth = t_hasText('گزارش سلامت سیستم') && t_hasText(PHP_VERSION);

t_clear();
$app->handleUpdate(t_msg($OWNER, '/backup'));
$backupCalls = t_calls('sendDocument');
$gotBackup = count($backupCalls) === 1 && str_ends_with((string)($backupCalls[0]['params']['document'] ?? ''), '.sql.gz');
$sqlDump = $app->make(\Uploderbot\Modules\Admin\BackupService::class)->generateSqlDump();
$hasSchemaAndRows = str_contains($sqlDump, 'CREATE TABLE IF NOT EXISTS') && str_contains($sqlDump, 'INSERT INTO');

$allMigs[5]($migDbCopy);
$allMigs[5]($migDbCopy); // idempotent check
$migDbCopy->insert('lock_rules', [
    'channel' => '@m5_ch', 'kind' => 'time', 'expires_at' => 123,
    'target_count' => 0, 'start_joins' => 0, 'created' => 100,
]);
$m5Rule = $migDbCopy->first('lock_rules', '*', ['channel' => '@m5_ch']);
$migDbCopy->close();
ok($gotHealth && $gotBackup && $hasSchemaAndRows && $m5Rule !== null, 'گزارش /health، تهیه بکاپ .sql.gz شامل DDL و مایگریشن ۵ با موفقیت اجرا شدند');

echo "━━━ 47) اعتبارسنجی ورودی‌های نامعتبر پنل (سرریز ساعت، تامبنیل غیرعکس و فرمت HTML) ━━━\n";
$app->users()->setStep($OWNER, 'none', '');
t_clear();
$app->handleUpdate(t_cb($OWNER, 'setexp|' . $multiCode));
$expPromptOk = t_hasText('<b>ساعت</b>') && !t_hasText('**ساعت**');
t_clear();
$app->handleUpdate(t_msg($OWNER, '999999'));
$expOverflowRejected = t_hasText('87600');
$app->users()->setStep($OWNER, 'none', '');

t_clear();
$app->handleUpdate(t_cb($OWNER, 'thumb|' . $multiCode));
t_clear();
$app->handleUpdate(t_msg($OWNER, 'not a photo'));
$thumbNonPhotoRejected = t_hasText('لطفا فقط عکس ارسال کنید');
$app->users()->setStep($OWNER, 'none', '');

$app->users()->setStep($OWNER, 'timedhrs', '@timed_overflow_ch');
t_clear();
$app->handleUpdate(t_msg($OWNER, '999999'));
$timedOverflowRejected = t_hasText('87600');
$app->users()->setStep($OWNER, 'none', '');
ok(
    $expPromptOk && $expOverflowRejected && $thumbNonPhotoRejected && $timedOverflowRejected,
    'سرریز ساعت انقضا/قفل، تامبنیل غیرعکس و برچسب HTML بدون خطا و با اعتبارسنجی دقیق کنترل شدند'
);

echo "━━━ 48) ساختار کیبورد صفحه‌ای پنل (owner و subadmin) ━━━\n";
$ownerHome = json_decode(\Uploderbot\Modules\Admin\PanelView::homeKeyboard(true), true);
$ownerButtons = array_merge(...array_map(fn($r) => array_column($r, 'text'), $ownerHome['keyboard'] ?? []));
$subHome = json_decode(\Uploderbot\Modules\Admin\PanelView::homeKeyboard(false), true);
$subButtons = array_merge(...array_map(fn($r) => array_column($r, 'text'), $subHome['keyboard'] ?? []));
ok(
    count($ownerButtons) === 9 && in_array('📢 ارسال همگانی', $ownerButtons, true) && in_array('👥 ادمین‌ها', $ownerButtons, true),
    'کیبورد صفحه اصلی owner شامل ۹ دکمه است'
);
ok(
    count($subButtons) === 7 && !in_array('📢 ارسال همگانی', $subButtons, true) && !in_array('👥 ادمین‌ها', $subButtons, true),
    'کیبورد صفحه اصلی ساب‌ادمین آیتم‌های ownerOnly را ندارد'
);
$allPagesValid = true;
foreach (array_keys(\Uploderbot\Modules\Admin\PanelView::PAGES) as $pageKey) {
    $pageKb = json_decode(\Uploderbot\Modules\Admin\PanelView::pageKeyboard($pageKey, true), true);
    $rows = $pageKb['keyboard'] ?? [];
    $lastRow = end($rows);
    $hasBack = is_array($lastRow) && ($lastRow[0]['text'] ?? '') === \Uploderbot\Modules\Admin\PanelView::BACK_LABEL;
    if (!$hasBack) {
        $allPagesValid = false;
    }
}
$subSettingsKb = json_decode(\Uploderbot\Modules\Admin\PanelView::pageKeyboard('settings', false), true);
$subSettingsBtns = array_merge(...array_map(fn($r) => array_column($r, 'text'), $subSettingsKb['keyboard'] ?? []));
ok(
    $allPagesValid && !in_array('🔺 روشن کردن', $subSettingsBtns, true) && !in_array('🔻 خاموش کردن', $subSettingsBtns, true),
    'همه صفحات پنل دکمه بازگشت دارند و آیتم‌های ownerOnly در صفحات ساب‌ادمین فیلتر می‌شوند'
);

echo "━━━ 49) RBAC ساب‌ادمین، ویرایش بسته، تگ‌ها و علاقه‌مندی‌ها ━━━\n";
$app->handleUpdate(t_msg(3000, '/start'));
$app->handleUpdate(t_msg($OWNER, '🧑‍🔧 تنظیمات ادمین'));
$app->handleUpdate(t_cb($OWNER, 'addadmin'));
$app->handleUpdate(t_msg($OWNER, '3000'));
t_clear();
$app->handleUpdate(t_cb($OWNER, 'rbac_tog|3000|locks'));
$app->handleUpdate(t_msg(3000, '🔐 قفل‌ها'));
ok(t_hasText('دسترسی لازم'), 'RBAC ساب‌ادمین محدود شده را از بخش قفل‌ها مسدود کرد');
$app->handleUpdate(t_cb($OWNER, 'rbac_tog|3000|locks'));
$app->admins()->remove(3000);

t_clear();
$app->handleUpdate(t_msg($OWNER, '📤 آپلود رسانه'));
$app->handleUpdate(t_photo($OWNER, 'PHOTO-EDIT-BASE-1'));
$app->handleUpdate(t_msg($OWNER, 'کپشن ویرایش'));
$editCode = '';
foreach (t_calls('sendMessage') as $c) {
    if (preg_match('#کد رسانه: <code>([A-Z0-9]{6})</code>#u', (string)($c['params']['text'] ?? ''), $m)) {
        $editCode = $m[1];
    }
}
t_clear();
$app->handleUpdate(t_msg($OWNER, '✏️ ویرایش بسته'));
$app->handleUpdate(t_msg($OWNER, $editCode));
ok(t_hasText('ویرایش بسته'), 'فرم ویرایشگر بسته باز شد');
$app->handleUpdate(t_cb($OWNER, "bitem_add|{$editCode}"));
$app->handleUpdate(t_photo($OWNER, 'PHOTO-EDIT-ADD-1'));
ok($app->media()->countByCode($editCode) === 2, 'فایل جدید از طریق ویرایشگر به بسته اضافه شد');
$editItems = $app->media()->byCode($editCode);
$secondItemId = (int)$editItems[1]['id'];
t_clear();
$app->handleUpdate(t_cb($OWNER, "bitem_up|{$editCode}|{$secondItemId}"));
$reordered = $app->media()->byCode($editCode);
ok($secondItemId > 0 && (int)$reordered[0]['id'] === $secondItemId, 'جابجایی ترتیب آیتم‌های بسته انجام شد');
$app->handleUpdate(t_cb($OWNER, "btag_add|{$editCode}"));
$app->handleUpdate(t_msg($OWNER, 'آزمایشی'));
t_clear();
$app->handleUpdate(t_cb($USER, 'tag|آزمایشی'));
ok(t_hasText("dl_{$editCode}"), 'فیلتر تگ لینک بسته را با Link::download برگرداند');
$app->handleUpdate(t_cb($USER, "fav|{$editCode}"));
t_clear();
$app->handleUpdate(t_msg($USER, '⭐ علاقه‌مندی‌ها'));
ok(t_hasText("dl_{$editCode}"), 'لیست علاقه‌مندی‌ها لینک بسته را بدون خطا نمایش داد');

echo "━━━ 50) ارسال هدفمند نمایندگان/ادمین‌ها، قفل رفرال، زمان‌بندی چنل و i18n ━━━\n";
$app->handleUpdate(t_msg(3100, '/start'));
$app->handleUpdate(t_msg($OWNER, '🤝 مدیریت نمایندگان'));
$app->handleUpdate(t_cb($OWNER, 'reseller_tog_ask'));
$app->handleUpdate(t_msg($OWNER, '3100'));
t_clear();
$app->handleUpdate(t_msg($OWNER, '✏️ ارسال به کاربران'));
$app->handleUpdate(t_cb($OWNER, 'bc_target|copy|resellers'));
ok(t_hasText('نمایندگان', 'editMessageText'), 'تغییر مخاطب همگانی به نمایندگان پیام را ویرایش کرد');
$app->handleUpdate(t_msg($OWNER, 'پیام مخصوص نمایندگان', 991));
$app->handleUpdate(t_msg($OWNER, '/send', 992));
t_clear();
$app->jobs()->processDue($app);
$copyCalls = t_calls('copyMessage');
$copyTargets = array_map(static fn (array $c): int => (int)$c['params']['chat_id'], $copyCalls);
ok($copyTargets === [3100], 'ارسال هدفمند نمایندگان فقط به نماینده ارسال شد و به سایر کاربران نشت نکرد');

$app->handleUpdate(t_msg($OWNER, '🤝 قفل رفرال'));
$app->handleUpdate(t_cb($OWNER, 'ref_lock_set'));
$app->handleUpdate(t_msg($OWNER, '1'));
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$editCode}"));
ok(t_hasText('دعوت'), 'قفل رفرال مانع دانلود پیش از تکمیل دعوت شد');
$app->handleUpdate(t_msg(3200, "/start ref_{$USER}"));
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$editCode}"));
ok(count(t_calls('sendPhoto')) >= 1, 'پس از ثبت دعوت، دانلود با قفل رفرال آزاد شد');
$app->settings()->set(['ref_lock_min' => 0]);

$app->settings()->set(['media_channel' => '@medch']);
$app->handleUpdate(t_cb($OWNER, 'sched_ch_ask'));
$app->handleUpdate(t_msg($OWNER, "{$editCode} 1"));
$schedJob = $app->db()->first('jobs', '*', ['type' => \Uploderbot\Modules\Upload\ScheduledChannelPostJob::TYPE, 'status' => 'pending']);
ok($schedJob !== null, 'کار زمان‌بندی ارسال به چنل در صف ثبت شد');
if ($schedJob !== null) {
    $app->db()->update('jobs', ['due_at' => time() - 1], ['id' => (int)$schedJob['id']]);
    t_clear();
    $app->jobs()->processDue($app);
    ok(count(t_calls('sendMediaGroup')) >= 1, 'ScheduledChannelPostJob بسته را به چنل ارسال کرد');
}
$app->settings()->set(['media_channel' => null]);

$app->handleUpdate(t_cb($USER, 'lang|en'));
t_clear();
$app->handleUpdate(t_msg($USER, '/start dl_NOPE99'));
ok(t_hasText('Media not found'), 'زبان انگلیسی پیام خطای دانلود را به انگلیسی برگرداند');
$app->handleUpdate(t_cb($USER, 'lang|fa'));

