<?php
declare(strict_types=1);

use Uploderbot\Core\App;
use Uploderbot\Core\Cache;
use Uploderbot\Core\Context;
use Uploderbot\Core\Database;
use Uploderbot\Core\Logger;
use Uploderbot\Core\Migrator;
use Uploderbot\Core\Router;
use Uploderbot\Shared\Jalali;

echo "━━━ [Unit] دیباگ، ردیابی، لاگر، Circuit Breaker، تنبل‌سازی بوت و مایگریشن ۱۴ ━━━\n";

// ۱) Logger: trace_id، سانسور توکن، stack trace محدود و چرخش حجم‌محور + شمارش خطاها
$unitLogDir = UPLODERBOT_ROOT . '/storage/tmp/unit_logs_' . getmypid();
if (!is_dir($unitLogDir)) {
    @mkdir($unitLogDir, 0755, true);
}
$unitLogFile = $unitLogDir . '/unit.log';
$unitLogger = new Logger($unitLogFile, 'debug', 420, 2);
$unitLogger->setTraceId('ut_100');
$scopedTrace = '';
$threwScope = false;
try {
    $unitLogger->withTrace('upd:55', function () use ($unitLogger, &$scopedTrace): void {
        $scopedTrace = $unitLogger->traceId();
        $prev = new \InvalidArgumentException('inner bot123456:SECRET_ABC_TOKEN_99');
        $outer = new \RuntimeException("outer\nmultiline", 0, $prev);
        $unitLogger->exception($outer, 'unit_ctx');
        throw $outer;
    });
} catch (\RuntimeException) {
    $threwScope = true;
}
$activeLogPath = $unitLogger->activeFilePath();
$logText1 = is_file($activeLogPath) ? (string)file_get_contents($activeLogPath) : '';
ok(
    $threwScope
    && $scopedTrace === 'ut_100|upd:55'
    && $unitLogger->traceId() === 'ut_100'
    && str_contains($logText1, '[trace_id=ut_100|upd:55]')
    && str_contains($logText1, '[unit_ctx] EXCEPTION RuntimeException: outer multiline')
    && str_contains($logText1, 'prev: InvalidArgumentException: inner bot<REDACTED>')
    && !str_contains($logText1, 'SECRET_ABC_TOKEN_99')
    && str_contains($logText1, '| trace: '),
    'Logger شناسه trace_id، زنجیره استثناها، stack trace و سانسور توکن را دقیق ثبت کرد'
);

// چرخش حجم‌محور و شمارش خطاها روی فایل فعال + چرخش‌یافته (با ردیف‌های هم‌اندازه و مستقل از طول stack trace)
$rotLogFile = $unitLogDir . '/rot.log';
$rotLogger = new Logger($rotLogFile, 'debug', 420, 2);
$rotLogger->setTraceId('rot_100');
$rotActivePath = $rotLogger->activeFilePath();
for ($li = 0; $li < 11; $li++) {
    $rotLogger->error('rotation error line ' . sprintf('%02d', $li) . ' ' . str_repeat('x', 80));
}
$rotated1 = $rotActivePath . '.1';
$rotated2 = $rotActivePath . '.2';
$rotated3 = $rotActivePath . '.3';
$errCountAll = $rotLogger->currentMonthErrorCount();
ok(
    is_file($rotated1) && is_file($rotated2) && !is_file($rotated3) && $errCountAll === 8,
    'چرخش حجم‌محور لاگ با سقف فایل چرخش‌یافته و شمارش کل خطاها کار کرد'
);

// warnThrottled و debugThrottled
$w1 = $unitLogger->warnThrottled('same_bucket', 'warn-1', 60);
$w2 = $unitLogger->warnThrottled('same_bucket', 'warn-2', 60);
$w3 = $unitLogger->warnThrottled('other_bucket', 'warn-3', 60);
ok($w1 === true && $w2 === false && $w3 === true, 'warnThrottled پیام تکراری در بازه cooldown را کنترل کرد');

$cleanupTempDir = static function (string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        @unlink($dir . '/' . $name);
    }
    @rmdir($dir);
};

// پاک‌سازی پوشه موقت لاگ تست
$cleanupTempDir($unitLogDir);

// ۲) Fatal Shutdown Handler و finishHttpResponse امن
$fatalDir = UPLODERBOT_ROOT . '/storage/tmp/unit_fatal_' . getmypid();
@mkdir($fatalDir, 0755, true);
$fatalLogger = new Logger($fatalDir . '/fatal.log', 'error', 0, 1);
$ignoredNull = App::handleShutdownError(null, $fatalLogger);
$ignoredWarn = App::handleShutdownError(['type' => E_WARNING, 'message' => 'warn', 'file' => 'a.php', 'line' => 1], $fatalLogger);
$loggedFatal = App::handleShutdownError(['type' => E_ERROR, 'message' => 'Allowed memory exhausted', 'file' => 'x.php', 'line' => 42], $fatalLogger);
$fatalContent = is_file($fatalLogger->activeFilePath()) ? (string)file_get_contents($fatalLogger->activeFilePath()) : '';
$cleanupTempDir($fatalDir);
ok(
    !$ignoredNull && !$ignoredWarn && $loggedFatal && str_contains($fatalContent, 'FATAL [1]: Allowed memory exhausted @ x.php:42'),
    'App::handleShutdownError خطای Fatal را ثبت و هشدار غیرخطایی را نادیده گرفت'
);

ob_start();
App::finishHttpResponse('ok', false);
$finishOut = (string)ob_get_clean();
ok($finishOut === 'ok', 'App::finishHttpResponse خروجی وب‌هوک را بدون خطا نوشت');

// ۳) تنبل‌سازی Reflection در Router (شامل عدم برخورد spl_object_id روی کلژرهای موقت)
$testRouter = new Router($app->container(), $app->logger());
$ctxFn = static function (Context $c): void {};
$appFn = static function (App $a, Context $c): void {};
$testRouter->command('/unit_ctx', $ctxFn);
$testRouter->callback('unit_app|', $appFn);
$eagerZero = $testRouter->reflectionCacheSize() === 0;
$ctxOnlyDetected = $testRouter->resolveExpectsApp($ctxFn) === false;
$appDetected = $testRouter->resolveExpectsApp($appFn) === true;
$cachedTwo = $testRouter->reflectionCacheSize() === 2;
// کلژرهای موقت متوالی (آزمون عدم برخورد spl_object_id پس از آزادسازی حافظه)
$temp1 = $testRouter->resolveExpectsApp(static function (Context $c): void {}) === false;
$temp2 = $testRouter->resolveExpectsApp(static function (App $a, Context $c): void {}) === true;
ok(
    $eagerZero && $ctxOnlyDetected && $appDetected && $cachedTwo && $temp1 && $temp2,
    'Router روی ثبت اولیه هیچ Reflection انجام نداد و فقط در فراخوانی واقعی کش کرد'
);

// ۴) Redis Circuit Breaker در Cache و fallback به DB
$cbDb = new Database(['type' => 'sqlite', 'file' => ':memory:']);
$cbDb->query('CREATE TABLE cache ("key" TEXT PRIMARY KEY, value TEXT NOT NULL, expires INTEGER NOT NULL)');
$cbLogDir = UPLODERBOT_ROOT . '/storage/tmp/unit_cb_' . getmypid();
@mkdir($cbLogDir, 0755, true);
$cbLogger = new Logger($cbLogDir . '/cb.log', 'debug', 0, 1);
$cbCache = new Cache($cbDb, ['enabled' => false], $cbLogger, 30);

$brokenRedis = new class {
    public int $calls = 0;
    public function get(string $k): mixed { $this->calls++; throw new \RuntimeException('Redis down'); }
    public function setex(string $k, int $ttl, string $v): mixed { $this->calls++; throw new \RuntimeException('Redis down'); }
    public function incr(string $k): mixed { $this->calls++; throw new \RuntimeException('Redis down'); }
    public function ping(): mixed { $this->calls++; throw new \RuntimeException('Redis down'); }
};
$cbCache->setRedisClientForTesting($brokenRedis);
$cbCache->set('cb_key', 'db_val', 60); // اولین خطا -> باز شدن مدار و ذخیره در DB
$callsAfterTrip = $brokenRedis->calls;
$valDuringOpen = $cbCache->get('cb_key'); // بدون تماس مجدد با Redis از DB می‌خواند
$incDuringOpen = $cbCache->increment('cb_cnt', 60);
$callsDuringOpen = $brokenRedis->calls;
$pingDuringOpen = $cbCache->pingRedis();
$cbLogStr = is_file($cbLogger->activeFilePath()) ? (string)file_get_contents($cbLogger->activeFilePath()) : '';
$cbCache->resetRedisCircuit();
$cbDb->close();
$cleanupTempDir($cbLogDir);
ok(
    $callsAfterTrip === 1
    && $cbCache->isRedisCircuitOpen() === false // پس از resetRedisCircuit
    && $valDuringOpen === 'db_val'
    && $incDuringOpen === 1
    && $callsDuringOpen === 1
    && !$pingDuringOpen
    && str_contains($cbLogStr, 'redis circuit opened'),
    'Redis Circuit Breaker در قطعی به DB/APCu سوییچ کرد و تماس‌های تکراری متوقف شدند'
);

// ۵) تست ایزوله بارگذاری تنبل Jalali و اجرای مستقل BackupJob/ChannelComposer بدون لود قبلی jdf.php
$phpExe = escapeshellarg(PHP_BINARY);
$rootEsc = var_export(UPLODERBOT_ROOT, true);
$runIsolatedPhp = static function (string $code, string $extraFlags = '') use ($phpExe): string {
    $tmpDir = UPLODERBOT_ROOT . '/storage/tmp';
    if (!is_dir($tmpDir)) {
        @mkdir($tmpDir, 0755, true);
    }
    $scriptPath = $tmpDir . '/probe_' . getmypid() . '_' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($scriptPath, "<?php\n" . $code . "\n");
    try {
        $flags = $extraFlags !== '' ? (' ' . $extraFlags) : '';
        return (string)shell_exec($phpExe . $flags . ' ' . escapeshellarg($scriptPath));
    } finally {
        @unlink($scriptPath);
    }
};

$lazyDbPath = UPLODERBOT_ROOT . '/storage/tmp/lazy_unit_db_' . getmypid() . '.sqlite';
$lazyCfgPath = UPLODERBOT_ROOT . '/storage/tmp/lazy_unit_cfg_' . getmypid() . '.php';
$lazyBaseCfg = require UPLODERBOT_ROOT . '/tests/config.test.php';
$lazyBaseCfg['database'] = ['type' => 'sqlite', 'file' => $lazyDbPath];
file_put_contents($lazyCfgPath, "<?php\nreturn " . var_export($lazyBaseCfg, true) . ";\n");
$lazyPdo = new \PDO('sqlite:' . $lazyDbPath);
$lazyPdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
harness_schema($lazyPdo);
$lazyPdo->exec("INSERT INTO users (user_id, created, first_name, joined_at, last_seen) VALUES (1000, '1404/01/01', 'Owner', 1700000000, 1700000000)");
$lazyPdo = null;

$lazyCfgEsc = var_export($lazyCfgPath, true);
$probeScript1 = '$root = ' . $rootEsc . ";\n"
    . 'putenv("UPLODERBOT_CONFIG=" . ' . $lazyCfgEsc . ');' . "\n"
    . 'require $root . "/src/bootstrap.php";' . "\n"
    . '$a = Uploderbot\Core\App::boot($root);' . "\n"
    . '$a->setApi(new class("T", $a->logger(), $a->cache()) extends Uploderbot\Core\TelegramAPI {' . "\n"
    . '    protected function httpCall(string $m, array $p): ?object { return (object)["ok" => true, "result" => (object)["message_id" => 1]]; }' . "\n"
    . '});' . "\n"
    . '$reflBoot = $a->router()->reflectionCacheSize();' . "\n"
    . '$jalBoot = Uploderbot\Shared\Jalali::isLoaded();' . "\n"
    . '$a->handleUpdate((object)["update_id" => 1, "message" => (object)["message_id" => 1, "from" => (object)["id" => 1000, "first_name" => "O"], "chat" => (object)["id" => 1000], "text" => "/ping"]]);' . "\n"
    . '$jalAfterPing = Uploderbot\Shared\Jalali::isLoaded();' . "\n"
    . '$ctrl = $a->make(Uploderbot\Modules\Upload\ChannelComposerController::class);' . "\n"
    . '$rm = new ReflectionMethod($ctrl, "parseScheduleTime");' . "\n"
    . '$ts = $rm->invoke($ctrl, "1410/01/15 12:30");' . "\n"
    . '$jalAfterSched = Uploderbot\Shared\Jalali::isLoaded();' . "\n"
    . 'echo json_encode(["rb" => $reflBoot, "jb" => $jalBoot, "jp" => $jalAfterPing, "js" => $jalAfterSched, "ts" => is_int($ts) && $ts > time()]);';

$out1 = $runIsolatedPhp($probeScript1, '-d extension=pdo_sqlite');
@unlink($lazyCfgPath);
@unlink($lazyDbPath);
@unlink($lazyDbPath . '-wal');
@unlink($lazyDbPath . '-shm');
$res1 = json_decode(trim($out1), true);
ok(
    is_array($res1)
    && ($res1['rb'] ?? -1) === 0
    && ($res1['jb'] ?? true) === false
    && ($res1['jp'] ?? true) === false
    && ($res1['js'] ?? false) === true
    && ($res1['ts'] ?? false) === true,
    'Jalali و Reflection در بوت و /ping لود نشدند و زمان‌بندی شمسی در پروسه تازه با Jalali::mktime کار کرد'
);

// ۵-ب) اجرای BackupJob در پروسه تازه بدون بارگذاری قبلی jdf.php
$probeBackup = '$root = ' . $rootEsc . ";\n"
    . 'putenv("UPLODERBOT_CONFIG=" . $root . "/tests/config.test.php");' . "\n"
    . 'require $root . "/src/bootstrap.php";' . "\n"
    . '$a = Uploderbot\Core\App::boot($root);' . "\n"
    . '$a->setApi(new class("T", $a->logger(), $a->cache()) extends Uploderbot\Core\TelegramAPI {' . "\n"
    . '    public array $caps = [];' . "\n"
    . '    protected function httpCall(string $m, array $p): ?object { if ($m === "sendDocument") { $this->caps[] = (string)($p["caption"] ?? ""); } return (object)["ok" => true, "result" => (object)["message_id" => 1]]; }' . "\n"
    . '});' . "\n"
    . '$beforeJal = Uploderbot\Shared\Jalali::isLoaded();' . "\n"
    . '$r = Uploderbot\Modules\Admin\BackupJob::handle($a, $a->jobs(), ["id" => 1], []);' . "\n"
    . '$afterJal = Uploderbot\Shared\Jalali::isLoaded();' . "\n"
    . 'echo json_encode(["before" => $beforeJal, "after" => $afterJal, "res" => $r, "caps" => $a->api()->caps]);';
$outBackup = $runIsolatedPhp($probeBackup, '-d extension=pdo_sqlite');
$resBackup = json_decode(trim($outBackup), true);
ok(
    is_array($resBackup)
    && ($resBackup['before'] ?? true) === false
    && ($resBackup['after'] ?? false) === true
    && ($resBackup['res'] ?? '') === 'done'
    && !empty($resBackup['caps'][0])
    && str_contains((string)$resBackup['caps'][0], 'بکاپ خودکار'),
    'BackupJob در پروسه تازه بدون لود قبلی jdf.php تاریخ شمسی را تولید کرد'
);

// ۶) مایگریشن ۱۴ (ایندکس‌های vip_until، آمار بازه‌ای، کش و رفرال)
$migs14 = Migrator::loadDirectory(UPLODERBOT_ROOT . '/database/migrations');
$idxDb = new Database(['type' => 'sqlite', 'file' => ':memory:']);
$idxDb->query('CREATE TABLE users (user_id INTEGER PRIMARY KEY, vip_until INTEGER NOT NULL DEFAULT 0)');
$idxDb->query('CREATE TABLE bundles (id INTEGER PRIMARY KEY, uploader_id INTEGER DEFAULT NULL, created_ts INTEGER NOT NULL DEFAULT 0)');
$idxDb->query('CREATE TABLE cache ("key" TEXT PRIMARY KEY, value TEXT NOT NULL, expires INTEGER NOT NULL)');
$idxDb->query('CREATE TABLE referrals (id INTEGER PRIMARY KEY, referrer_id INTEGER NOT NULL, referred_id INTEGER NOT NULL)');
$idxDb->query('CREATE TABLE download_history (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL, bundle_code TEXT NOT NULL, downloaded_at INTEGER NOT NULL)');
$migs14[14]($idxDb);
$migs14[14]($idxDb); // بررسی idempotent بودن اجرای مجدد
$createdIndexes = array_map(
    static fn (array $r): string => (string)($r['name'] ?? ''),
    $idxDb->fetchAll("SELECT name FROM sqlite_master WHERE type = 'index'")
);
$idxDb->close();
ok(
    isset($migs14[14])
    && in_array('idx_users_vip_until', $createdIndexes, true)
    && in_array('idx_bundles_created_uploader', $createdIndexes, true)
    && in_array('idx_cache_expires', $createdIndexes, true)
    && in_array('idx_ref_referrer', $createdIndexes, true)
    && in_array('idx_dl_history_time_user', $createdIndexes, true),
    'مایگریشن ۱۴ تمام ۵ ایندکس کارایی را به‌صورت idempotent ایجاد کرد'
);
