<?php
declare(strict_types=1);

namespace Uploderbot\Core;

use Uploderbot\Core\Jobs\DeleteMessageJob;
use Uploderbot\Core\Jobs\EditNoticeJob;
use Uploderbot\Core\Jobs\WebhookUpdateJob;
use Uploderbot\Core\Middleware\AntiSpamMiddleware;
use Uploderbot\Core\Middleware\AutoRegisterMiddleware;
use Uploderbot\Core\Middleware\BanGuardMiddleware;
use Uploderbot\Core\Middleware\BotStatusMiddleware;
use Uploderbot\Core\Middleware\FilterUnsupportedUpdateMiddleware;
use Uploderbot\Core\Middleware\LoadUserContextMiddleware;
use Uploderbot\Core\Middleware\NoopCallbackMiddleware;
use Uploderbot\Core\Middleware\PluginReceivedMiddleware;
use Uploderbot\Modules\Admin\AdminRepository;
use Uploderbot\Modules\Admin\BackupJob;
use Uploderbot\Modules\Admin\FeatureService;
use Uploderbot\Modules\Admin\SettingsSchemaController;
use Uploderbot\Modules\Broadcast\BroadcastJob;
use Uploderbot\Modules\Locks\LockRuleRepository;
use Uploderbot\Modules\Media\MediaRepository;
use Uploderbot\Modules\Upload\ScheduledChannelPostJob;
use Uploderbot\Modules\User\UserRepository;
use Uploderbot\Shared\Bidi;

/**
 * کانتینر مرکزی و نقطه اجرای برنامه (نسخه VPS / PHP 8.4+)
 */
final class App
{
    private static ?App $instance = null;
    private static bool $shutdownRegistered = false;
    private static ?Logger $activeLogger = null;

    private readonly string $rootDir;
    private Config $config;
    private Logger $logger;
    private Database $db;
    private Settings $settings;
    private Cache $cache;
    private TelegramAPI $api;
    private Auth $auth;
    private Router $router;
    private PluginManager $plugins;
    private JobQueue $jobs;
    private UserRepository $users;
    private MediaRepository $media;
    private AdminRepository $admins;
    private LockRuleRepository $lockRules;
    private Container $container;
    private MiddlewarePipeline $pipeline;

    /** @var array<string, mixed>|null */
    private ?array $schema = null;

    private function __construct(string $rootDir, Config $config)
    {
        $this->rootDir = rtrim($rootDir, '/\\');
        $this->config = $config;
    }

    public static function instance(): ?App
    {
        return self::$instance;
    }

    public static function boot(string $rootDir): App
    {
        if (self::$instance !== null) {
            return self::$instance;
        }
        $app = new self($rootDir, Config::load($rootDir));
        self::$instance = $app;
        $app->initServices();
        return $app;
    }

    public static function bootCore(string $rootDir): App
    {
        if (self::$instance !== null) {
            return self::$instance;
        }
        $app = new self($rootDir, Config::load($rootDir));
        self::$instance = $app;
        date_default_timezone_set((string)$app->config->get('timezone', 'Asia/Tehran'));
        $app->logger = new Logger(
            $app->rootDir . '/' . (string)$app->config->get('log_file', 'storage/logs/error.log'),
            (string)$app->config->get('log_level', 'info'),
            max(0, (int)$app->config->get('log_max_bytes', Logger::DEFAULT_MAX_BYTES))
        );
        $app->registerErrorHandlers();
        $app->db = new Database((array)$app->config->get('database', []));
        return $app;
    }

    private function initServices(): void
    {
        date_default_timezone_set((string)$this->config->get('timezone', 'Asia/Tehran'));
        $this->logger = new Logger(
            $this->rootDir . '/' . (string)$this->config->get('log_file', 'storage/logs/error.log'),
            (string)$this->config->get('log_level', 'info'),
            max(0, (int)$this->config->get('log_max_bytes', Logger::DEFAULT_MAX_BYTES))
        );
        $this->registerErrorHandlers();

        $this->db       = new Database((array)$this->config->get('database', []));
        $this->cache    = new Cache($this->db, (array)$this->config->get('redis', []), $this->logger);
        $this->settings = new Settings($this->db, ['owner' => $this->config->get('owner')], $this->cache);
        $proxy          = trim((string)$this->config->get('proxy', ''));
        $this->api      = new TelegramAPI(
            (string)$this->config->get('token', ''),
            $this->logger,
            $this->cache,
            $proxy !== '' ? $proxy : null
        );

        $configAdmins = array_map('intval', (array)$this->config->get('admins', []));
        $owner = (int)$this->config->get('owner', 0);
        if ($owner > 0 && !in_array($owner, $configAdmins, true)) {
            $configAdmins[] = $owner;
        }

        $this->users     = new UserRepository($this->db);
        $this->media     = new MediaRepository($this->db);
        $this->admins    = new AdminRepository($this->db);
        $this->lockRules = new LockRuleRepository($this->db);
        $this->auth      = new Auth($configAdmins, $this->admins);
        $this->jobs      = new JobQueue($this->db, $this->logger);

        $this->jobs->registerHandler(JobQueue::TYPE_BROADCAST, [BroadcastJob::class, 'handle']);
        $this->jobs->registerHandler(JobQueue::TYPE_DELETE_MSG, [DeleteMessageJob::class, 'handle']);
        $this->jobs->registerHandler(JobQueue::TYPE_EDIT_NOTICE, [EditNoticeJob::class, 'handle']);
        $this->jobs->registerHandler(JobQueue::TYPE_WEBHOOK_UPDATE, [WebhookUpdateJob::class, 'handle']);
        $this->jobs->registerHandler(JobQueue::TYPE_BACKUP, [BackupJob::class, 'handle']);
        $this->jobs->registerHandler(JobQueue::TYPE_SCHED_CHANNEL, [ScheduledChannelPostJob::class, 'handle']);

        $this->container = new Container();
        $this->registerContainerCore();

        $this->router  = new Router($this->container, $this->logger);
        $this->router->setPermissionResolver(static function (self $app, int $uid, string $perm): bool {
            /** @var FeatureService $features */
            $features = $app->make(FeatureService::class);
            return $features->hasPermission($uid, $perm, false);
        });
        $this->container->instance(Router::class, $this->router);

        $this->plugins = new PluginManager($this, (array)$this->config->get('plugins_disabled', []));
        $this->container->instance(PluginManager::class, $this->plugins);

        $this->pipeline = $this->buildPipeline();
        $this->container->instance(MiddlewarePipeline::class, $this->pipeline);

        ModuleLoader::register($this, $this->router, dirname(__DIR__) . '/Modules');

        $this->plugins->discover($this->rootDir . '/plugins');
    }

    private function registerContainerCore(): void
    {
        foreach ([
            self::class               => $this,
            Config::class             => $this->config,
            Logger::class             => $this->logger,
            Database::class           => $this->db,
            Cache::class              => $this->cache,
            Settings::class           => $this->settings,
            TelegramAPI::class        => $this->api,
            UserRepository::class     => $this->users,
            MediaRepository::class    => $this->media,
            AdminRepository::class    => $this->admins,
            LockRuleRepository::class => $this->lockRules,
            Auth::class               => $this->auth,
            JobQueue::class           => $this->jobs,
        ] as $class => $instance) {
            $this->container->instance($class, $instance);
        }
    }

    private function buildPipeline(): MiddlewarePipeline
    {
        return (new MiddlewarePipeline())
            ->pipe(new FilterUnsupportedUpdateMiddleware())
            ->pipe(new NoopCallbackMiddleware())
            ->pipe(new LoadUserContextMiddleware())
            ->pipe(new BotStatusMiddleware())
            ->pipe(new BanGuardMiddleware())
            ->pipe(new AntiSpamMiddleware())
            ->pipe(new AutoRegisterMiddleware())
            ->pipe(new PluginReceivedMiddleware());
    }

    private function registerErrorHandlers(): void
    {
        $logger = $this->logger;
        self::$activeLogger = $logger;
        $isCli = PHP_SAPI === 'cli';

        if (is_dir($logger->dir())) {
            ini_set('error_log', $logger->dir() . '/php-error.log');
        }

        set_exception_handler(static function (\Throwable $e) use ($logger, $isCli): void {
            $logger->exception($e, 'uncaught');
            if ($isCli) {
                fwrite(STDERR, 'EXCEPTION: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n");
            } else {
                if (!headers_sent()) {
                    http_response_code(200);
                }
                echo 'ok';
            }
            exit(1);
        });

        set_error_handler(static function (int $severity, string $message, string $file, int $line) use ($logger): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            $logger->error("PHP [{$severity}]: {$message} @ {$file}:{$line}");
            return true;
        });

        if (!self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function(static function (): void {
                self::handleShutdownError(error_get_last());
            });
        }
    }

    /**
     * ثبت خطای Fatal هنگام خاموشی غیرمنتظره PHP (قابل تست مستقل و امن در بوت‌های مکرر)
     * @param array{type?: int, message?: string, file?: string, line?: int}|null $error
     */
    public static function handleShutdownError(?array $error, ?Logger $loggerOverride = null): bool
    {
        if ($error === null) {
            return false;
        }
        $type = (int)($error['type'] ?? 0);
        $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];
        if (!in_array($type, $fatalTypes, true)) {
            return false;
        }
        $logger = $loggerOverride ?? self::$instance?->logger ?? self::$activeLogger;
        $msg = (string)($error['message'] ?? 'unknown fatal error');
        $file = (string)($error['file'] ?? '');
        $line = (int)($error['line'] ?? 0);
        $logger?->error("FATAL [{$type}]: {$msg} @ {$file}:{$line}");

        if ($loggerOverride === null && PHP_SAPI !== 'cli' && !headers_sent()) {
            http_response_code(200);
            echo 'ok';
        }
        return true;
    }

    /**
     * ارسال پاسخ سریع HTTP 200 به تلگرام و فلش امن بافر خروجی در FastCGI، LiteSpeed و Apache/mod_php
     */
    public static function finishHttpResponse(string $body = 'ok', bool $flushBuffers = true): void
    {
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            @ini_set('zlib.output_compression', '0');
            http_response_code(200);
            header('Content-Type: text/plain');
            header('X-Accel-Buffering: no');
        }

        if (function_exists('fastcgi_finish_request')) {
            echo $body;
            fastcgi_finish_request();
            return;
        }
        if (function_exists('litespeed_finish_request')) {
            echo $body;
            litespeed_finish_request();
            return;
        }

        $hasPriorBufferOutput = false;
        if (ob_get_level() > 0) {
            foreach (ob_get_status(true) as $bufStatus) {
                if ((int)($bufStatus['buffer_used'] ?? 0) > 0) {
                    $hasPriorBufferOutput = true;
                    break;
                }
            }
            if (!$hasPriorBufferOutput && ((int)ob_get_length()) > 0) {
                $hasPriorBufferOutput = true;
            }
        }
        $zlibRaw = (string)ini_get('zlib.output_compression');
        $zlibEnabled = $zlibRaw !== '' && $zlibRaw !== '0' && strcasecmp($zlibRaw, 'off') !== 0;

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            header('Content-Encoding: none');
            header('Connection: close');
            if (!$hasPriorBufferOutput && !$zlibEnabled) {
                header('Content-Length: ' . strlen($body));
            }
        }

        echo $body;

        if ($flushBuffers) {
            while (ob_get_level() > 0) {
                if (!@ob_end_flush()) {
                    break;
                }
            }
            @flush();
        }
    }

    public function rootDir(): string          { return $this->rootDir; }
    public function config(): Config           { return $this->config; }
    public function logger(): Logger           { return $this->logger; }
    public function db(): Database             { return $this->db; }
    public function settings(): Settings       { return $this->settings; }
    public function cache(): Cache             { return $this->cache; }
    public function api(): TelegramAPI         { return $this->api; }
    public function auth(): Auth               { return $this->auth; }
    public function router(): Router           { return $this->router; }
    public function plugins(): PluginManager   { return $this->plugins; }
    public function jobs(): JobQueue           { return $this->jobs; }
    public function users(): UserRepository          { return $this->users; }
    public function media(): MediaRepository         { return $this->media; }
    public function admins(): AdminRepository        { return $this->admins; }
    public function lockRules(): LockRuleRepository  { return $this->lockRules; }
    public function container(): Container     { return $this->container; }

    public function make(string $class): object
    {
        return $this->container->get($class);
    }

    public function setApi(TelegramAPI $api): void
    {
        $this->api = $api;
        if (isset($this->container)) {
            $this->container->instance(TelegramAPI::class, $api);
            $this->container->forgetTransientServices(
                self::class,
                Config::class,
                Logger::class,
                Database::class,
                Cache::class,
                Settings::class,
                TelegramAPI::class,
                UserRepository::class,
                MediaRepository::class,
                AdminRepository::class,
                LockRuleRepository::class,
                Auth::class,
                JobQueue::class,
                Router::class,
                PluginManager::class,
                MiddlewarePipeline::class
            );
        }
    }

    /** @return array<string, mixed> */
    public function schema(): array
    {
        if ($this->schema === null) {
            $loaded = require $this->rootDir . '/config/settings-schema.php';
            $this->schema = is_array($loaded) ? $loaded : [];
        }
        return $this->schema;
    }

    /** @param array<string, array<string, mixed>> $entries */
    public function extendSchema(array $entries): void
    {
        $merged = array_merge($this->schema(), $entries);
        $this->schema = $merged;
        /** @var SettingsSchemaController $controller */
        $controller = $this->container->get(SettingsSchemaController::class);
        $controller->registerSchemaRoutes($this->router, $entries, true);
    }

    public function notifyAdmins(string $text, ?string $keyboard = null, string $parseMode = 'HTML'): void
    {
        $adminIds = $this->auth->configAdminIds();
        if ($adminIds === []) {
            return;
        }
        if (count($adminIds) === 1) {
            $this->api->sendText($text, $keyboard, null, $adminIds[0], $parseMode);
            return;
        }
        $lang = $this->api->directionLang();
        $formatted = $parseMode === 'HTML' ? Bidi::formatHtml($text, $lang) : Bidi::formatPlain($text, $lang);
        $requests = [];
        foreach ($adminIds as $adminId) {
            $requests[] = [
                'method' => 'sendMessage',
                'params' => [
                    'chat_id'                  => $adminId,
                    'text'                     => $formatted,
                    'reply_markup'             => $keyboard,
                    'parse_mode'               => $parseMode,
                    'disable_web_page_preview' => true,
                ],
            ];
        }
        $this->api->callBatch($requests, min(10, count($requests)));
    }

    /**
     * ارسال اعلان چندزبانه به تمام ادمین‌ها بر اساس زبان هر ادمین
     * @param callable(string): array{text: string, keyboard?: ?string} $builder
     */
    public function notifyAdminsLocalized(callable $builder, string $parseMode = 'HTML'): void
    {
        $adminIds = $this->auth->configAdminIds();
        if ($adminIds === []) {
            return;
        }
        if (count($adminIds) === 1) {
            $adminId = $adminIds[0];
            $lang = $this->users->langOf($adminId);
            $built = $builder($lang);
            $this->api->withLang($lang, fn () => $this->api->sendText($built['text'], $built['keyboard'] ?? null, null, $adminId, $parseMode));
            return;
        }
        $requests = [];
        foreach ($adminIds as $adminId) {
            $lang = $this->users->langOf($adminId);
            $built = $builder($lang);
            $formatted = $parseMode === 'HTML' ? Bidi::formatHtml($built['text'], $lang) : Bidi::formatPlain($built['text'], $lang);
            $requests[] = [
                'method' => 'sendMessage',
                'params' => [
                    'chat_id'                  => $adminId,
                    'text'                     => $formatted,
                    'reply_markup'             => $built['keyboard'] ?? null,
                    'parse_mode'               => $parseMode,
                    'disable_web_page_preview' => true,
                ],
            ];
        }
        $this->api->callBatch($requests, min(10, count($requests)));
    }

    public function handleWebhook(): void
    {
        $this->verifySecret();
        $raw = (string)file_get_contents('php://input', false, null, 0, 1048576);
        $this->handleRawJson($raw);
    }

    public function handleRawJson(string $raw): void
    {
        if ($raw === '') {
            return;
        }
        $decoded = json_decode($raw);
        if (!is_object($decoded)) {
            return;
        }
        $this->handleUpdate($decoded);
    }

    /** اجرای امن آپدیت صف‌شده/وب‌هوک (در صورت بروز استثنا، خطا لاگ می‌شود و دیمون متوقف نمی‌شود) */
    public function safeHandleRawJson(string $raw, string $context = 'queued_update'): bool
    {
        try {
            $this->handleRawJson($raw);
            return true;
        } catch (\Throwable $e) {
            $this->logger->exception($e, $context);
            return false;
        }
    }

    public function handleCliFile(string $path): void
    {
        if (!is_file($path)) {
            return;
        }
        $this->handleRawJson((string)file_get_contents($path));
    }

    public function handleUpdate(?object $rawUpdate): void
    {
        $update = new Update($rawUpdate);
        $updId = ($rawUpdate !== null && isset($rawUpdate->update_id)) ? (int)$rawUpdate->update_id : 0;
        $fromId = $update->fromId();
        $scope = 'upd:' . $updId . ($fromId > 0 ? ':u:' . $fromId : '');

        $this->logger->withTrace($scope, function () use ($update): void {
            $state = new UpdatePipelineContext($this, $update);
            $this->pipeline->run($state, function (UpdatePipelineContext $done): void {
                if ($done->ctx !== null) {
                    $this->router->dispatch($this, $done->ctx);
                }
            });
        });
    }

    public function verifySecret(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        $installKey = (string)$this->config->get('install_key', '');
        $token = (string)$this->config->get('token', '');
        $expected = substr(hash('sha256', $installKey . $token), 0, 24);
        $received = (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
        if ($token === '' || $received === '' || !hash_equals($expected, $received)) {
            http_response_code(403);
            exit('forbidden');
        }
    }
}
