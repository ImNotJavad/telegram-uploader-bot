<?php
declare(strict_types=1);

/**
 * تست‌های یکپارچه فاز ۱ تا ۳: ردیابی خطای بی‌صدا، سلامت عمیق، رفع باگ صف/کاربر/آمار، بکاپ سبک و batch ادمین
 */

echo "━━━ 64) ثبت هشدار در بلوک‌های catch سابقاً ساکت و گزارش عمیق /health ━━━\n";
$logPath64 = $app->logger()->activeFilePath();
$beforeLogSize = is_file($logPath64) ? (int)filesize($logPath64) : 0;

$origApi64 = $app->api();
$throwStorageApi = new class('TEST-TOKEN', $app->logger(), $app->cache()) extends TestAPI {
    public function httpCall(string $method, array $params): ?object
    {
        if (in_array($method, ['sendPhoto', 'deleteMessage'], true) && (string)($params['chat_id'] ?? '') === '-100999888') {
            throw new \RuntimeException('simulated storage channel outage');
        }
        return parent::httpCall($method, $params);
    }
};
$app->setApi($throwStorageApi);
$app->settings()->set(['storage_channel' => '-100999888']);
$app->handleUpdate(t_msg($OWNER, '📤 آپلود رسانه'));
$app->handleUpdate(t_photo($OWNER, 'OBS-STORE-1'));
$app->handleUpdate(t_msg($OWNER, 'تست لاگ کانال ذخیره'));
$obsCode = '';
foreach (t_calls('sendMessage') as $c) {
    if (preg_match('#کد رسانه: <code>([A-Z0-9]{6})</code>#u', (string)($c['params']['text'] ?? ''), $m)) {
        $obsCode = $m[1];
    }
}
$app->db()->query(
    'UPDATE bundle_items SET storage_msg_id = 777 WHERE bundle_id = (SELECT id FROM bundles WHERE code = :c LIMIT 1)',
    [':c' => $obsCode]
);
$app->handleUpdate(t_msg($OWNER, "/del {$obsCode}"));
$app->settings()->set(['storage_channel' => null]);
$app->setApi($origApi64);

$afterLogChunk = '';
if (is_file($logPath64)) {
    $fh = fopen($logPath64, 'rb');
    if ($fh !== false) {
        fseek($fh, $beforeLogSize);
        $afterLogChunk = (string)stream_get_contents($fh);
        fclose($fh);
    }
}
ok(
    $obsCode !== ''
    && str_contains($afterLogChunk, 'ارسال بکاپ به کانال ذخیره ناموفق بود')
    && str_contains($afterLogChunk, 'حذف پیام ذخیره'),
    'خطای کانال ذخیره در آپلود و حذف بدون شکست عملیات با هشدار کنترل‌شده لاگ شد'
);

// بررسی عمیق /health (کش، دیسک و چنل‌های قفل سالم و خراب)
$app->settings()->set(['channels' => '@health_ok_ch']);
t_clear();
$app->handleUpdate(t_msg($OWNER, '/health'));
$healthOkPass = t_hasText('کش: ✅ سالم')
    && t_hasText('فضای دیسک:')
    && t_hasText('چنل‌های قفل: ✅ 1/1 در دسترس')
    && t_hasText('حجم لاگ:');

putenv('TEST_FORCE_LEFT=1');
$app->settings()->set(['channels' => '@health_broken_ch']);
t_clear();
$app->handleUpdate(t_msg($OWNER, '/health'));
$healthBrokenPass = t_hasText('چنل‌های قفل: ⚠️ 0/1') && t_hasText('@health_broken_ch');
putenv('TEST_FORCE_LEFT');
$app->settings()->set(['channels' => null]);
ok($healthOkPass && $healthBrokenPass, 'گزارش /health سلامت کش، فضای دیسک و دسترسی چنل‌های قفل را دقیق نشان داد');

echo "━━━ 65) تاب‌آوری آپدیت خطادار، وضعیت kicked/بازگشت کاربر، فیلتر بازه‌ای top_dl/top_up و سقف تلاش صف ━━━\n";
$app->router()->command('/boom_test_cmd', static function (): void {
    throw new \RuntimeException('simulated update crash');
});
$boomRaw = (string)json_encode(t_msg($USER, '/boom_test_cmd'));
$safeOk = $app->safeHandleRawJson($boomRaw);
$pingOk = $app->safeHandleRawJson((string)json_encode(t_msg($USER, '/ping')));
$logAfterBoom = is_file($logPath64) ? (string)file_get_contents($logPath64) : '';
ok(
    $safeOk === false && $pingOk === true && str_contains($logAfterBoom, '[queued_update] EXCEPTION RuntimeException: simulated update crash'),
    'safeHandleRawJson استثنای آپدیت خراب را بدون توقف دیمون لاگ کرد و پردازش بعدی ادامه یافت'
);

// تست kicked، عضویت مجدد (member) و پاک شدن left_at + is_blocked هنگام بازگشت کاربر
$kickedMsg = t_left($USER);
$kickedMsg->chat_member->new_chat_member->status = 'kicked';
t_clear();
$app->handleUpdate($kickedMsg);
$afterKick = $app->users()->find($USER);
$kickMarkedNoWarn = (int)($afterKick['left_at'] ?? 0) > 0 && count(t_calls('sendMessage')) === 0;

$rejoinMsg = t_left($USER);
$rejoinMsg->chat_member->new_chat_member->status = 'member';
$app->handleUpdate($rejoinMsg);
$afterRejoin = $app->users()->find($USER);

$app->handleUpdate(t_left($USER)); // دوباره left
$app->users()->markBlocked([$USER]);
$app->cache()->set("u_seen:{$USER}", '1', 300); // حتی با وجود کش فعال، left_at و is_blocked باید صفر شوند
$app->handleUpdate(t_msg($USER, '/ping'));
$afterReturn = $app->users()->find($USER);
ok(
    $kickMarkedNoWarn
    && (int)($afterRejoin['left_at'] ?? -1) === 0
    && (int)($afterReturn['left_at'] ?? -1) === 0
    && (int)($afterReturn['is_blocked'] ?? -1) === 0,
    'رویداد kicked/member و بازگشت کاربر وضعیت left_at و is_blocked را دقیق به‌روزرسانی کرد'
);

// تست بازه زمانی روی top_dl و top_up + پروجکشن صحیح user_id بدون ردیف در جدول users
$now65 = time();
$pdo65 = t_pdo();
$pdo65->exec("DELETE FROM download_history WHERE user_id IN (8801, 8802)");
$pdo65->exec("DELETE FROM bundles WHERE uploader_id IN (8803, 8804)");
$app->users()->ensure(8802, '2026-12-07', 'کاربر دوم', 'u8802');
$app->users()->ensure(8804, '2026-12-07', 'آپلودر دوم', 'u8804');

// کاربر 8801 در users وجود ندارد؛ ۵ دانلود ۱۰ روز پیش و ۲ دانلود ۵ دقیقه پیش دارد
for ($d = 0; $d < 5; $d++) {
    $app->db()->insert('download_history', ['user_id' => 8801, 'bundle_code' => 'OLD1', 'downloaded_at' => $now65 - (10 * 86400)]);
}
for ($d = 0; $d < 2; $d++) {
    $app->db()->insert('download_history', ['user_id' => 8801, 'bundle_code' => 'NEW1', 'downloaded_at' => $now65 - 300]);
}
for ($d = 0; $d < 3; $d++) {
    $app->db()->insert('download_history', ['user_id' => 8802, 'bundle_code' => 'NEW2', 'downloaded_at' => $now65 - 200]);
}

$statsSvc65 = $app->make(\Uploderbot\Modules\Analytics\StatsService::class);
$topDl1h = $statsSvc65->userList('top_dl', 3600, 10);
$topDl30d = $statsSvc65->userList('top_dl', 30 * 86400, 10);

// آپلودر 8803 در users وجود ندارد؛ ۴ آپلود ۱۰ روز پیش و ۱ آپلود ۵ دقیقه پیش دارد
for ($u = 0; $u < 4; $u++) {
    $app->media()->create(['code' => 'UPOLD' . $u, 'file_id' => 'UPOLD-F-' . $u, 'type' => 'photo', 'uploader_id' => 8803, 'created_ts' => $now65 - (10 * 86400)]);
}
$app->media()->create(['code' => 'UPNEW1', 'file_id' => 'UPNEW-F-1', 'type' => 'photo', 'uploader_id' => 8803, 'created_ts' => $now65 - 300]);
for ($u = 0; $u < 2; $u++) {
    $app->media()->create(['code' => 'UPNEW2' . $u, 'file_id' => 'UPNEW2-F-' . $u, 'type' => 'photo', 'uploader_id' => 8804, 'created_ts' => $now65 - 200]);
}
$topUp1h = $statsSvc65->userList('top_up', 3600, 10);
$topUp30d = $statsSvc65->userList('top_up', 30 * 86400, 10);

$dl1hIds = array_map(static fn (array $r): int => (int)$r['user_id'], $topDl1h);
$dl1hMap = [];
foreach ($topDl1h as $r) { $dl1hMap[(int)$r['user_id']] = (int)$r['metric']; }
$dl30dMap = [];
foreach ($topDl30d as $r) { $dl30dMap[(int)$r['user_id']] = (int)$r['metric']; }
$up1hMap = [];
foreach ($topUp1h as $r) { $up1hMap[(int)$r['user_id']] = (int)$r['metric']; }
$up30dMap = [];
foreach ($topUp30d as $r) { $up30dMap[(int)$r['user_id']] = (int)$r['metric']; }

ok(
    ($dl1hMap[8802] ?? 0) === 3
    && ($dl1hMap[8801] ?? 0) === 2
    && in_array(8801, $dl1hIds, true)
    && ($dl30dMap[8801] ?? 0) === 7
    && ($up1hMap[8804] ?? 0) === 2
    && ($up1hMap[8803] ?? 0) === 1
    && ($up30dMap[8803] ?? 0) === 5,
    'فیلتر بازه زمانی و پروجکشن user_id در top_dl و top_up دقیق کار کرد'
);

// هم‌خوانی سقف تلاش صف JobQueue (تست attempts >= MAX_ATTEMPTS و missing_handler)
$exhaustedId = $app->jobs()->enqueue('exhausted_test_job', ['x' => 1], time() - 5);
$app->db()->update('jobs', ['attempts' => \Uploderbot\Core\JobQueue::MAX_ATTEMPTS], ['id' => $exhaustedId]);
$missingHandlerId = $app->jobs()->enqueue('no_such_handler_job', [], time() - 5);
t_clear();
$app->jobs()->processDue($app, 50);
$exRow = $app->jobs()->find($exhaustedId);
$mhRow = $app->jobs()->find($missingHandlerId);
ok(
    ($exRow['status'] ?? '') === 'failed'
    && ($mhRow['status'] ?? '') === 'failed'
    && t_hasText('پس از 3 تلاش ناموفق متوقف شد')
    && t_hasText('no_such_handler_job'),
    'JobQueue جاب‌های به سقف‌رسیده و بدون هندلر را failed کرد و به مالک هشدار داد'
);

echo "━━━ 66) حذف داده‌های موقت از بکاپ و ارسال هم‌زمان اعلان به ادمین‌ها ━━━\n";
$app->cache()->set('backup_transient_skip', 'should-not-appear-in-dump', 600);
$doneJobId = $app->jobs()->enqueue('done_backup_test', ['tag' => 'DONE_MARKER_SKIP'], time() - 10);
$app->jobs()->complete($doneJobId);
$pendingJobId = $app->jobs()->enqueue('pending_backup_test', ['tag' => 'PENDING_MARKER_KEEP'], time() + 3600);
$failedJobId = $app->jobs()->enqueue('failed_backup_test', ['tag' => 'FAILED_MARKER_KEEP'], time() - 10);
$app->db()->update('jobs', ['status' => 'failed'], ['id' => $failedJobId]);

$backupSql = $app->make(\Uploderbot\Modules\Admin\BackupService::class)->generateSqlDump();
$app->jobs()->cancel($pendingJobId);
$app->db()->delete('jobs', ['id' => [$doneJobId, $pendingJobId, $failedJobId]]);
$app->cache()->forget('backup_transient_skip');
ok(
    preg_match('/CREATE TABLE IF NOT EXISTS\s+`?cache`?/i', $backupSql) === 1
    && preg_match('/CREATE TABLE IF NOT EXISTS\s+`?jobs`?/i', $backupSql) === 1
    && !str_contains($backupSql, 'backup_transient_skip')
    && !str_contains($backupSql, 'DONE_MARKER_SKIP')
    && str_contains($backupSql, 'PENDING_MARKER_KEEP')
    && str_contains($backupSql, 'FAILED_MARKER_KEEP'),
    'BackupService ساختار جداول را حفظ و ردیف‌های موقت cache و کارهای done را حذف کرد'
);

// ارسال دسته‌ای اعلان ادمین‌ها (App::notifyAdmins، contactSend، تیکت، پاسخ کاربر و تایید آپلود عمومی)
$multiDbPath = UPLODERBOT_ROOT . '/storage/tmp/multi_admin_db_' . getmypid() . '.sqlite';
$multiCfgPath = UPLODERBOT_ROOT . '/storage/tmp/multi_admin_cfg_' . getmypid() . '.php';
$baseCfg = require UPLODERBOT_ROOT . '/tests/config.test.php';
$baseCfg['admins'] = [1001, 1002];
$baseCfg['database'] = ['type' => 'sqlite', 'file' => $multiDbPath];
file_put_contents($multiCfgPath, "<?php\nreturn " . var_export($baseCfg, true) . ";\n");
$multiPdo = new \PDO('sqlite:' . $multiDbPath);
$multiPdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
harness_schema($multiPdo);
$multiPdo = null;

$runFeatureProbe = static function (string $code, string $extraFlags = ''): string {
    $tmpDir = UPLODERBOT_ROOT . '/storage/tmp';
    if (!is_dir($tmpDir)) {
        @mkdir($tmpDir, 0755, true);
    }
    $scriptPath = $tmpDir . '/fprobe_' . getmypid() . '_' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($scriptPath, "<?php\n" . $code . "\n");
    try {
        $flags = $extraFlags !== '' ? (' ' . $extraFlags) : '';
        return (string)shell_exec(escapeshellarg(PHP_BINARY) . $flags . ' ' . escapeshellarg($scriptPath));
    } finally {
        @unlink($scriptPath);
    }
};

$rootEsc = var_export(UPLODERBOT_ROOT, true);
$cfgEsc = var_export($multiCfgPath, true);
$multiProbe = '$root = ' . $rootEsc . ";\n"
    . 'putenv("UPLODERBOT_CONFIG=" . ' . $cfgEsc . ');' . "\n"
    . 'require $root . "/src/bootstrap.php";' . "\n"
    . '$a = Uploderbot\Core\App::boot($root);' . "\n"
    . '$spy = new class("TEST-TOKEN", $a->logger(), $a->cache()) extends Uploderbot\Core\TelegramAPI {' . "\n"
    . '    public int $batchCalls = 0;' . "\n"
    . '    public array $log = [];' . "\n"
    . '    public function callBatch(array $requests, int $concurrency = 10): array {' . "\n"
    . '        $this->batchCalls++;' . "\n"
    . '        $out = [];' . "\n"
    . '        foreach ($requests as $k => $r) {' . "\n"
    . '            $this->log[] = ["method" => $r["method"], "params" => $r["params"] ?? []];' . "\n"
    . '            $out[$k] = (object)["ok" => true, "result" => (object)["message_id" => 500 + $k]];' . "\n"
    . '        }' . "\n"
    . '        return $out;' . "\n"
    . '    }' . "\n"
    . '    protected function httpCall(string $method, array $params): ?object {' . "\n"
    . '        $this->log[] = ["method" => $method, "params" => $params];' . "\n"
    . '        if ($method === "getMe") return (object)["ok" => true, "result" => (object)["id" => 111, "username" => "testbot"]];' . "\n"
    . '        if ($method === "getChatMember") return (object)["ok" => true, "result" => (object)["status" => "member"]];' . "\n"
    . '        return (object)["ok" => true, "result" => (object)["message_id" => 700]];' . "\n"
    . '    }' . "\n"
    . '};' . "\n"
    . '$a->setApi($spy);' . "\n"
    . '$u = 2000; $mid = 9000;' . "\n"
    . '$mkMsg = static function (string $t) use ($u, &$mid): object { $mid++; return (object)["update_id" => $mid, "message" => (object)["message_id" => $mid, "from" => (object)["id" => $u, "first_name" => "Test"], "chat" => (object)["id" => $u], "text" => $t]]; };' . "\n"
    . '$mkPhoto = static function (string $fid) use ($u, &$mid): object { $mid++; return (object)["update_id" => $mid, "message" => (object)["message_id" => $mid, "from" => (object)["id" => $u, "first_name" => "Test"], "chat" => (object)["id" => $u], "photo" => [(object)["file_id" => $fid, "file_size" => 1234]]]]; };' . "\n"
    . '$mkCb = static function (string $d) use ($u, &$mid): object { $mid++; return (object)["update_id" => $mid, "callback_query" => (object)["id" => "cb" . $mid, "from" => (object)["id" => $u, "first_name" => "Test"], "message" => (object)["message_id" => $mid, "chat" => (object)["id" => $u]], "data" => $d]]; };' . "\n"
    . '$targets = static function (array $log, string $method): array { $t = []; foreach ($log as $c) { if ($c["method"] === $method) { $t[] = (int)($c["params"]["chat_id"] ?? 0); } } return $t; };' . "\n"
    . '$a->handleUpdate($mkMsg("/start"));' . "\n"
    . '$spy->log = []; $spy->batchCalls = 0; $a->notifyAdmins("multi-admin-alert"); $b1 = $spy->batchCalls; $nT = $targets($spy->log, "sendMessage");' . "\n"
    . '$a->settings()->set(["contact_active" => "on"]);' . "\n"
    . '$a->handleUpdate($mkMsg("💬 ارتباط با ما")); $spy->log = []; $spy->batchCalls = 0; $a->handleUpdate($mkMsg("سلام به ادمین‌ها")); $b2 = $spy->batchCalls; $cFwd = $targets($spy->log, "forwardMessage"); $cMsg = $targets($spy->log, "sendMessage");' . "\n"
    . '$a->handleUpdate($mkCb("tkt_new|support")); $spy->log = []; $spy->batchCalls = 0; $a->handleUpdate($mkPhoto("TKT-BATCH-PHOTO-66")); $b3 = $spy->batchCalls; $tFwd = $targets($spy->log, "forwardMessage"); $tMsg = $targets($spy->log, "sendMessage");' . "\n"
    . '$tid = (int)$a->db()->fetchColumn("SELECT MAX(id) FROM tickets WHERE user_id = ?", [$u]);' . "\n"
    . '$a->handleUpdate($mkCb("tkt_ureply|" . $tid)); $spy->log = []; $spy->batchCalls = 0; $a->handleUpdate($mkMsg("پاسخ پیگیری کاربر")); $b4 = $spy->batchCalls; $trMsg = $targets($spy->log, "sendMessage");' . "\n"
    . '$a->settings()->set(["public_upload" => "on", "moderation_active" => "on", "daily_quota" => 10]);' . "\n"
    . '$a->handleUpdate($mkMsg("📤 آپلود فایل")); $spy->log = []; $spy->batchCalls = 0; $a->handleUpdate($mkPhoto("PUB-BATCH-PHOTO-66")); $b5 = $spy->batchCalls; $pMod = $targets($spy->log, "sendPhoto");' . "\n"
    . 'echo json_encode(["b" => [$b1, $b2, $b3, $b4, $b5], "nT" => $nT, "cFwd" => $cFwd, "cMsg" => $cMsg, "tFwd" => $tFwd, "tMsg" => $tMsg, "trMsg" => $trMsg, "pMod" => $pMod]);';

$multiOut = $runFeatureProbe($multiProbe, '-d extension=pdo_sqlite');
@unlink($multiCfgPath);
@unlink($multiDbPath);
@unlink($multiDbPath . '-wal');
@unlink($multiDbPath . '-shm');
$multiRes = json_decode(trim($multiOut), true);

$allThree = static fn (array $targets): bool =>
    in_array(1000, $targets, true) && in_array(1001, $targets, true) && in_array(1002, $targets, true);

ok(
    is_array($multiRes)
    && ($multiRes['b'] ?? []) === [1, 2, 2, 1, 1]
    && $allThree((array)($multiRes['nT'] ?? []))
    && $allThree((array)($multiRes['cFwd'] ?? [])) && $allThree((array)($multiRes['cMsg'] ?? []))
    && $allThree((array)($multiRes['tFwd'] ?? [])) && $allThree((array)($multiRes['tMsg'] ?? []))
    && $allThree((array)($multiRes['trMsg'] ?? []))
    && $allThree((array)($multiRes['pMod'] ?? [])),
    'اعلان ادمین‌ها در App::notifyAdmins، تماس، تیکت و تایید آپلود به‌صورت batch به همه ادمین‌ها ارسال شد'
);

// تست فلش بافرهای تودرتو در finishHttpResponse (غیر FastCGI)
$flushProbe = '$root = ' . $rootEsc . '; require $root . "/src/bootstrap.php";' . "\n"
    . '$base = ob_get_level(); ob_start(); ob_start();' . "\n"
    . 'Uploderbot\Core\App::finishHttpResponse("ok", true);' . "\n"
    . 'echo "|" . (ob_get_level() === $base ? "FLUSHED" : "LEAK");';
$flushOut = trim($runFeatureProbe($flushProbe));
ok($flushOut === 'ok|FLUSHED', 'finishHttpResponse در حالت غیر FastCGI تمام بافرهای تودرتو را ایمن تخلیه کرد');
