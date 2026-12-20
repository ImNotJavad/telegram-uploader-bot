<?php
declare(strict_types=1);

/**
 * تست‌های تاب‌آوری، کش، صف وب‌هوک، آلبوم چندتایی و مایگریشن‌ها ۱ تا ۴
 */

echo "━━━ 31) کوئری‌های مدل، Migrator و حذف کلی ━━━\n";
$mig = new \Uploderbot\Core\Migrator($app->db(), $app->logger());
$mig->run([1 => static function (): void {}]);
ok($mig->currentVersion() === 1, 'Migrator::currentVersion نسخه درست را برگرداند');
ok($app->media()->countWithPassword() >= 1, 'Media::countWithPassword بدون خطا شمارش کرد');
// قفل lease کار و retry تا failed
$failJobId = $app->jobs()->enqueue('unknown_or_fail_test', [], time() - 5);
$app->jobs()->registerHandler('unknown_or_fail_test', static function () {
    return \Uploderbot\Core\JobQueue::RESULT_FAIL;
});
$app->jobs()->processDue($app);
$jRow = $app->jobs()->find($failJobId);
ok((int)$jRow['attempts'] === 1 && (int)$jRow['due_at'] > time(), 'کار ناموفق با تاخیر دوباره زمان‌بندی شد');
t_pdo()->exec("UPDATE jobs SET due_at = " . (time() - 5) . " WHERE id = {$failJobId}");
$app->jobs()->processDue($app);
t_pdo()->exec("UPDATE jobs SET due_at = " . (time() - 5) . " WHERE id = {$failJobId}");
$app->jobs()->processDue($app);
ok(($app->jobs()->find($failJobId)['status'] ?? '') === 'failed', 'پس از ۳ تلاش وضعیت کار failed شد');
// حذف کلی رسانه‌ها
t_clear();
$app->handleUpdate(t_cb($OWNER, 'delsure'));
ok($app->media()->countAll() === 0, 'حذف کلی همه رسانه‌ها را پاک کرد');

echo "━━━ 32) آنتی‌اسپم کاربر جدید، 429 در broadcast و extendSchema ━━━\n";
$app->settings()->set(['antispam' => 'on', 'antispam_time' => 10]);
t_clear();
$app->handleUpdate(t_msg(5000, '/start'));
$firstSent = count(t_calls('sendMessage'));
t_clear();
$app->handleUpdate(t_msg(5000, 'پیام دوم کاربر جدید'));
ok($firstSent === 1 && count(t_calls('sendMessage')) === 0, 'آنتی‌اسپم برای پیام دوم کاربر جدید هم اعمال شد');
$app->settings()->set(['antispam' => 'off']);

$origApi2 = $app->api();
$floodApi = new class('TEST-TOKEN', $app->logger(), $app->cache()) extends TestAPI {
    public function httpCall(string $method, array $params): ?object
    {
        if ($method === 'copyMessage') {
            $GLOBALS['__tg'][] = ['method' => $method, 'params' => $params];
            return (object)['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests', 'parameters' => (object)['retry_after' => 45]];
        }
        return parent::httpCall($method, $params);
    }
};
$app->setApi($floodApi);
$bcId = $app->jobs()->enqueue(\Uploderbot\Core\JobQueue::TYPE_BROADCAST, [
    'mode' => 'copy', 'from_chat' => $OWNER, 'message_id' => 999, 'offset' => 0, 'ok' => 0, 'fail' => 0,
], time() - 1);
$app->jobs()->processDue($app);
$bcRow = $app->jobs()->find($bcId);
$bcPayload = json_decode((string)($bcRow['payload'] ?? '{}'), true);
$expectedRetryCount = $app->users()->countAll() - 1;
ok(
    ($bcRow['status'] ?? '') === 'pending'
    && (int)($bcRow['due_at'] ?? 0) >= time() + 40
    && count((array)($bcPayload['retry_ids'] ?? [])) === $expectedRetryCount
    && (int)($bcPayload['fail'] ?? -1) === 0,
    'خطای 429 همگانی در callBatch کاربران ناموفق را در retry_ids ذخیره و زمان‌بندی مجدد کرد'
);
$app->setApi($origApi2);
t_clear();
t_pdo()->exec('UPDATE jobs SET due_at = ' . (time() - 1) . ' WHERE id = ' . (int)$bcId);
$app->jobs()->processDue($app);
$retrySentIds = array_map(static function (array $c): int {
    return (int)($c['params']['chat_id'] ?? 0);
}, t_calls('copyMessage'));
ok(
    !$app->jobs()->isRunning(\Uploderbot\Core\JobQueue::TYPE_BROADCAST)
    && count($retrySentIds) === $expectedRetryCount
    && count(array_unique($retrySentIds)) === $expectedRetryCount
    && !in_array($OWNER, $retrySentIds, true),
    'دور بعدی کرون تمام کاربران retry_ids را بدون جاانداختن یا تکرار ارسال کرد'
);

$app->extendSchema([
    'test_ext_toggle' => ['type' => 'toggle', 'toggle_cb' => 'testexttoggle', 'on_msg' => 'on', 'off_msg' => 'off'],
]);
ok(isset($app->router()->callbackRoutes()['testexttoggle']), 'extendSchema مسیر تنظیم جدید را خودکار ثبت کرد');

echo "━━━ 33) فیلتر چت گروهی، callback منقضی، timezone و MAX در top ━━━\n";
t_clear();
$groupMsg = t_msg($USER, '/start');
$groupMsg->message->chat->type = 'group';
$app->handleUpdate($groupMsg);
ok(count(t_calls('sendMessage')) === 0, 'پیام چت گروهی نادیده گرفته شد');

t_clear();
$app->handleUpdate(t_cb($USER, 'expired_button_xyz'));
ok(t_hasText('منقضی شده یا معتبر نیست', 'answerCallbackQuery'), 'callback نامعتبر/منقضی پاسخ هشدار گرفت');

ok(date_default_timezone_get() === 'Asia/Tehran', 'منطقه زمانی یکپارچه Asia/Tehran تنظیم شد');

// بررسی MAX(downloads) برای بسته چندفایلی
$app->handleUpdate(t_msg($OWNER, '📂 آپلود گروهی'));
$app->handleUpdate(t_msg($OWNER, '/skip'));
$app->handleUpdate(t_photo($OWNER, 'MAX-BUNDLE-1'));
$app->handleUpdate(t_photo($OWNER, 'MAX-BUNDLE-2'));
$app->handleUpdate(t_msg($OWNER, 'اتمام اپلود'));
$maxBCode = '';
foreach (t_calls('sendMessage') as $c) {
    if (preg_match('#کد رسانه: <code>([A-Z0-9]{6})</code>#u', (string)($c['params']['text'] ?? ''), $m)) {
        $maxBCode = $m[1];
    }
}
$app->handleUpdate(t_msg($USER, "/start dl_{$maxBCode}"));
$topRows = $app->media()->top(5);
$topMatch = null;
foreach ($topRows as $tr) {
    if ($tr['code'] === $maxBCode) {
        $topMatch = (int)$tr['downloads'];
    }
}
ok($topMatch === 1, 'بسته چندفایلی در top با MAX(downloads) شمارش شد نه SUM');

// پاک‌سازی تک‌فایل یتیم هنگام لغو آپلود گروهی زیر ۲ فایل
t_clear();
$app->handleUpdate(t_msg($OWNER, '📂 آپلود گروهی'));
$app->handleUpdate(t_msg($OWNER, '/skip'));
$app->handleUpdate(t_photo($OWNER, 'ORPHAN-1'));
$app->handleUpdate(t_msg($OWNER, 'اتمام اپلود'));
ok($app->media()->byFileId('ORPHAN-1') === null && t_hasText('حداقل دو رسانه'), 'تک‌فایل یتیم آپلود گروهی ناموفق پاک شد');

echo "━━━ 34) مهاجرت v2 به file_likes و شمارش blocked در broadcast ━━━\n";
// شبیه‌سازی جدول قدیمی files با لایک JSON روی دیتابیس مجزای حافظه و اجرای مایگریشن ۲
$migDb = new \Uploderbot\Core\Database(['type' => 'sqlite', 'file' => ':memory:']);
$migDb->query('CREATE TABLE users (user_id INTEGER PRIMARY KEY, ban TEXT)');
$migDb->query('CREATE TABLE settings (id INTEGER PRIMARY KEY, ad_active TEXT)');
$migDb->query('INSERT INTO settings VALUES (1, "yes")');
$migDb->query('CREATE TABLE files (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, file_id TEXT, thumb TEXT, type TEXT, size TEXT, caption TEXT, password TEXT, max_dl INTEGER DEFAULT 0, downloads INTEGER DEFAULT 0, likes INTEGER DEFAULT 0, dislikes INTEGER DEFAULT 0, likers TEXT, created TEXT)');
$migDb->insert('files', [
    'id' => 99001, 'code' => 'LEGACY1', 'file_id' => 'LEG-FID-1', 'type' => 'photo',
    'downloads' => 7, 'password' => 'p1', 'likes' => 2, 'likers' => '[9001, 9002]', 'created' => '1405/01/01',
]);
$allMigs = \Uploderbot\Core\Migrator::loadDirectory(UPLODERBOT_ROOT . '/database/migrations');
$allMigs[1]($migDb);
$allMigs[2]($migDb);
$migratedCount = $migDb->count('file_likes', ['file_id' => 99001]);
ok($migratedCount === 2, 'مایگریشن ۲ لایک‌های JSON قدیمی را به file_likes منتقل کرد');

// شمارش کاربران بلاک‌کرده (403) و Keyset Pagination در BroadcastJob
$origApi3 = $app->api();
$block403Api = new class('TEST-TOKEN', $app->logger(), $app->cache()) extends TestAPI {
    public function httpCall(string $method, array $params): ?object
    {
        if ($method === 'copyMessage' && (int)($params['chat_id'] ?? 0) === 4000) {
            $GLOBALS['__tg'][] = ['method' => $method, 'params' => $params];
            return (object)['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot was blocked by the user'];
        }
        return parent::httpCall($method, $params);
    }
};
$app->setApi($block403Api);
$app->config()->set('send_batch', 2); // اجبار به چند دسته با Keyset Pagination
$app->jobs()->enqueue(\Uploderbot\Core\JobQueue::TYPE_BROADCAST, [
    'mode' => 'copy', 'from_chat' => $OWNER, 'message_id' => 777,
    'last_id' => 0, 'offset' => 0, 'ok' => 0, 'fail' => 0, 'blocked' => 0,
], time() - 1);
$app->jobs()->processDue($app); // دسته اول (1000, 2000)
$pendingBc = $app->jobs()->findPending(\Uploderbot\Core\JobQueue::TYPE_BROADCAST);
ok($pendingBc !== null, 'BroadcastJob با Keyset Pagination به دسته بعدی زمان‌بندی شد');
while ($pendingBc = $app->jobs()->findPending(\Uploderbot\Core\JobQueue::TYPE_BROADCAST)) {
    t_pdo()->exec('UPDATE jobs SET due_at = ' . (time() - 1) . ' WHERE id = ' . (int)$pendingBc['id']);
    $app->jobs()->processDue($app);
}
$app->settings()->load();
ok(!$app->jobs()->isRunning(\Uploderbot\Core\JobQueue::TYPE_BROADCAST) && $app->settings()->int('blocked', 0) === 1, 'تعداد کاربران بلاک‌کرده (403) در settings.blocked ذخیره شد');
$app->config()->set('send_batch', 200);
$app->setApi($origApi3);

echo "━━━ 35) کش برترین‌ها و قفل عضویت، آمار تجمیعی، بودجه زمانی broadcast و مایگریشن ۳ ━━━\n";
$app->settings()->set(['top_active' => 'on']);
t_clear();
$app->handleUpdate(t_msg($USER, '🌟 بیشترین دانلودی ها 🌟'));
$topCacheHit = $app->cache()->get('top_msg:' . max(1, $app->settings()->int('top_limit', 20)) . ':0');
ok($topCacheHit !== null && strpos($topCacheHit, $maxBCode) !== false, 'لیست برترین‌ها در کش ذخیره شد');
$app->settings()->set(['top_active' => 'off']);

// کش کوتاه‌مدت مثبت Channel::joinOk (۱۵ ثانیه)
$app->settings()->set(['channels' => '@pubch_cache_test']);
t_clear();
\Uploderbot\Shared\Channel::joinOk($app->api(), $app->settings(), 6000, $app->cache());
$firstCalls = count(t_calls('getChatMember'));
t_clear();
\Uploderbot\Shared\Channel::joinOk($app->api(), $app->settings(), 6000, $app->cache());
$secondCalls = count(t_calls('getChatMember'));
ok($firstCalls === 1 && $secondCalls === 0, 'نتیجه مثبت joinOk از کش خوانده شد و getChatMember تکراری نزد');
$app->settings()->set(['channels' => null]);

// آمار تجمیعی User و Media
$uStats = $app->users()->statsCounts();
$mStats = $app->media()->statsCounts();
ok($uStats['total'] === $app->users()->countAll() && $mStats['total'] === $app->media()->countAll(), 'کوئری‌های تجمیعی آمار با شمارش قبلی برابرند');

// مایگریشن ۳: پاک‌سازی likers قدیمی روی دیتابیس مهاجرت‌یافته
$allMigs[3]($migDb);
$likersLeft = $migDb->fetchColumn('SELECT COUNT(*) FROM files WHERE likers IS NOT NULL');
ok((int)$likersLeft === 0, 'مایگریشن ۳ ستون قدیمی likers را پاک‌سازی کرد');

// پاک‌سازی لاگ‌های قدیمی Logger::prune + اتصال مجدد Database::ensureConnected
$oldLog = dirname(UPLODERBOT_ROOT . '/' . (string)$app->config()->get('log_file')) . '/error-2020-01.log';
file_put_contents($oldLog, "old log\n");
$prunedLogs = $app->logger()->prune(3);
ok($prunedLogs >= 1 && !is_file($oldLog), 'Logger::prune فایل لاگ قدیمی را پاک کرد');
$app->db()->ensureConnected();
ok($app->users()->countAll() >= 1, 'Database::ensureConnected اتصال را زنده نگه داشت');

// تست بودجه زمانی BroadcastJob (توقف امن و زمان‌بندی فوری)
$origApi4 = $app->api();
$slowApi = new class('TEST-TOKEN', $app->logger(), $app->cache()) extends TestAPI {
    public function httpCall(string $method, array $params): ?object
    {
        if ($method === 'copyMessage') {
            usleep(2000);
        }
        return parent::httpCall($method, $params);
    }
};
$app->setApi($slowApi);
$app->config()->set('broadcast_chunk', 2);
$app->config()->set('broadcast_budget', 0.001);
$budgetJobId = $app->jobs()->enqueue(\Uploderbot\Core\JobQueue::TYPE_BROADCAST, [
    'mode' => 'copy', 'from_chat' => $OWNER, 'message_id' => 888,
    'last_id' => 0, 'offset' => 0, 'ok' => 0, 'fail' => 0, 'blocked' => 0,
], time() - 1);
$app->jobs()->processDue($app);
$budgetRow = $app->jobs()->find($budgetJobId);
ok(($budgetRow['status'] ?? '') === 'pending', 'BroadcastJob با بودجه زمانی متوقف و برای ادامه زمان‌بندی شد');
$app->jobs()->cancel($budgetJobId);
$app->config()->set('broadcast_chunk', 10);
$app->config()->set('broadcast_budget', 20.0);
$app->setApi($origApi4);

echo "━━━ 36) کوئری ترکیبی کاربر/ادمین، ابطال کش برترین‌ها پس از دانلود و مسیر سریع noop ━━━\n";
$unknownLookup = $app->users()->findWithAdmin(999999);
ok($unknownLookup['user'] === null && $unknownLookup['is_subadmin'] === false, 'findWithAdmin برای کاربر ناشناس نتیجه خالی برمی‌گرداند');

$app->admins()->add($USER);
$adminLookup = $app->users()->findWithAdmin($USER);
$app->admins()->remove($USER);
$afterRemoveLookup = $app->users()->findWithAdmin($USER);
ok(
    $adminLookup['user'] !== null
    && (int)($adminLookup['user']['user_id'] ?? 0) === $USER
    && $adminLookup['is_subadmin'] === true
    && $afterRemoveLookup['is_subadmin'] === false,
    'findWithAdmin ردیف کاربر و وضعیت ساب‌ادمین را در یک کوئری برمی‌گرداند'
);

$app->settings()->set(['top_active' => 'on']);
$topKey36 = 'top_msg:' . max(1, $app->settings()->int('top_limit', 20)) . ':0';
t_clear();
$app->handleUpdate(t_msg($USER, '🌟 بیشترین دانلودی ها 🌟'));
$cachedBeforeDl = $app->cache()->get($topKey36);
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$maxBCode}"));
$cachedAfterDl = $app->cache()->get($topKey36);
$app->settings()->set(['top_active' => 'off']);
ok($cachedBeforeDl !== null && $cachedAfterDl === null, 'کش لیست برترین‌ها پس از دانلود رسانه خودکار ابطال شد');

t_clear();
$app->handleUpdate(t_cb(7777, 'noop'));
ok(count(t_calls('answerCallbackQuery')) === 1 && $app->users()->find(7777) === null, 'دکمه noop بدون ثبت کاربر یا کوئری اضافه پاسخ سریع گرفت');

echo "━━━ 37) موتور PDO بدون Medoo، DI Container و UserState ساخت‌یافته ━━━\n";
$badIdentCaught = false;
try {
    $app->db()->select('users; DROP TABLE users', '*');
} catch (\InvalidArgumentException) {
    $badIdentCaught = true;
}
$badOpCaught = false;
try {
    $app->db()->count('users', ['user_id[LIKE_BAD]' => 1]);
} catch (\InvalidArgumentException) {
    $badOpCaught = true;
}
ok($badIdentCaught && $badOpCaught, 'Database PDO شناسه‌ها و عملگرهای مشکوک را بدون نادیده‌گرفتن رد می‌کند');

$statsCtrl = $app->make(\Uploderbot\Modules\Analytics\StatsController::class);
$stateJson = \Uploderbot\Core\UserState::encode(['code' => 'ABC123', 'until' => 1700000000]);
$parsedJson = \Uploderbot\Core\UserState::parseSeenWait($stateJson);
$parsedLegacy = \Uploderbot\Core\UserState::parseSeenWait('ABC123|1700000000');
ok(
    $statsCtrl instanceof \Uploderbot\Modules\Analytics\StatsController
    && $parsedJson['code'] === 'ABC123' && $parsedJson['until'] === 1700000000
    && $parsedLegacy['code'] === 'ABC123' && $parsedLegacy['until'] === 1700000000,
    'Container تزریق وابستگی را انجام داد و UserState هر دو فرمت JSON و | را پارس کرد'
);

echo "━━━ 38) مایگریشن ۴ (نرمال‌سازی files به bundles + bundle_items با حفظ شناسه لایک) ━━━\n";
$allMigs[4]($migDb);
$migBundle = $migDb->first('bundles', '*', ['code' => 'LEGACY1']);
$migItem = $migDb->first('bundle_items', '*', ['id' => 99001]);
$legacyStillExists = false;
try {
    $migDb->query('SELECT 1 FROM files LIMIT 1');
    $legacyStillExists = true;
} catch (\Throwable) {
}
$migDbCopy = $migDb;
ok(
    $migBundle !== null
    && (int)$migBundle['downloads'] === 7
    && (string)$migBundle['password'] === 'p1'
    && $migItem !== null
    && (int)$migItem['bundle_id'] === (int)$migBundle['id']
    && !$legacyStillExists,
    'مایگریشن ۴ جدول files را با حفظ شناسه آیتم‌ها به bundles و bundle_items منتقل کرد'
);
$allMigs[6]($migDb);
$migratedPassword = (string)$migDb->fetchColumn('SELECT password FROM bundles WHERE code = :code', [':code' => 'LEGACY1']);
ok($migratedPassword !== 'p1' && password_verify('p1', $migratedPassword), 'مایگریشن ۶ پسوردهای plaintext قدیمی را هش می‌کند');

echo "━━━ 39) صف آپدیت وب‌هوک VPS (WebhookUpdateJob) و Env Loader ━━━\n";
t_clear();
$rawWebhookUpdate = json_encode(t_msg($USER, '/ping'));
$whJobId = $app->jobs()->enqueue(\Uploderbot\Core\JobQueue::TYPE_WEBHOOK_UPDATE, ['raw' => $rawWebhookUpdate], time() - 1);
$app->jobs()->processDue($app);
$whJobRow = $app->jobs()->find($whJobId);
ok(
    ($whJobRow['status'] ?? '') === 'done' && t_hasText('pong'),
    'WebhookUpdateJob آپدیت صف‌شده را از طریق JobQueue و Router پردازش کرد'
);

$envTmp = sys_get_temp_dir() . '/uploderbot_env_test_' . getmypid() . '.env';
file_put_contents($envTmp, "# sample comment\nUB_TEST_STR=\"hello-vps\"\nUB_TEST_BOOL=true\nUB_TEST_INT=6380\n");
\Uploderbot\Core\Env::reset();
\Uploderbot\Core\Env::loadFile($envTmp);
@unlink($envTmp);
ok(
    \Uploderbot\Core\Env::get('UB_TEST_STR') === 'hello-vps'
    && \Uploderbot\Core\Env::bool('UB_TEST_BOOL') === true
    && \Uploderbot\Core\Env::int('UB_TEST_INT') === 6380,
    'پارسر Env فایل .env را بدون وابستگی خارجی خواند'
);

echo "━━━ 40) آلبوم چندتایی بالای ۱۰ فایل (تحویل و ارسال به چنل) ━━━\n";
$app->settings()->set(['album' => 'on', 'like_active' => 'off', 'media_channel' => '@media_ch_multi']);
t_clear();
$app->handleUpdate(t_msg($OWNER, '📂 آپلود گروهی'));
$app->handleUpdate(t_msg($OWNER, 'آلبوم ۱۲ تایی'));
for ($idx = 1; $idx <= 12; $idx++) {
    $app->handleUpdate(t_photo($OWNER, "MULTI-ALBUM-{$idx}"));
}
$app->handleUpdate(t_msg($OWNER, 'اتمام اپلود'));
$multiCode = '';
foreach (t_calls('sendMessage') as $c) {
    if (preg_match('#کد رسانه: <code>([A-Z0-9]{6})</code>#u', (string)($c['params']['text'] ?? ''), $m)) {
        $multiCode = $m[1];
    }
}
t_clear();
$app->handleUpdate(t_msg($USER, "/start dl_{$multiCode}"));
$albumDeliveryCalls = t_calls('sendMediaGroup');
t_clear();
$app->handleUpdate(t_cb($OWNER, "send|{$multiCode}"));
$albumChannelCalls = t_calls('sendMediaGroup');
ok(
    count($albumDeliveryCalls) === 2 && count($albumChannelCalls) === 2,
    'بسته ۱۲ فایلی در تحویل و چنل به ۲ آلبوم مجزا (۱۰ + ۲) تقسیم شد'
);
$app->settings()->set(['album' => 'off', 'media_channel' => null]);

