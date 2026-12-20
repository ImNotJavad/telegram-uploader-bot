<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * کانتینر پیکربندی ربات — ترکیب config.php و متغیرهای محیطی (.env / ENV)
 */
final class Config
{
    /** @var array<string, mixed> */
    private array $data;

    /** @param array<string, mixed> $data */
    public function __construct(array $data)
    {
        $data['log_level'] = (string)($data['log_level'] ?? 'info');
        $data['cron_key']  = (string)($data['cron_key'] ?? '');
        $data['timezone']  = (string)($data['timezone'] ?? 'Asia/Tehran');
        $this->data = $data;
    }

    /** بارگذاری config/app.php (یا فایل اوورراید UPLODERBOT_CONFIG) از پوشه ریشه */
    public static function load(string $rootDir): self
    {
        $override = getenv('UPLODERBOT_CONFIG');
        $isTestOverride = ($override !== false && $override !== '' && is_file($override));
        $path = $isTestOverride ? $override : $rootDir . '/config/app.php';

        $returned = require $path;
        if (is_array($returned)) {
            $data = $returned;
        } elseif (isset($config) && is_array($config)) {
            $data = $config;
        } else {
            $data = [];
        }

        // در تست‌های محلی (UPLODERBOT_CONFIG) فایل .env تولید بارگذاری نمی‌شود
        if (!$isTestOverride) {
            $envName = getenv('UPLODERBOT_ENV');
            $envFile = ($envName !== false && $envName !== '')
                ? $rootDir . '/' . basename($envName)
                : $rootDir . '/.env';
            Env::loadFile($envFile);
            $data = self::applyEnvOverrides($data);
        }

        return new self($data);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function applyEnvOverrides(array $data): array
    {
        $map = [
            'BOT_TOKEN'   => 'token',
            'BOT_PROXY'   => 'proxy',
            'INSTALL_KEY' => 'install_key',
            'CRON_KEY'    => 'cron_key',
            'LOG_FILE'    => 'log_file',
            'LOG_LEVEL'   => 'log_level',
            'TIMEZONE'    => 'timezone',
        ];
        foreach ($map as $envKey => $cfgKey) {
            $val = Env::get($envKey);
            if ($val !== null) {
                $data[$cfgKey] = $val;
            }
        }
        $owner = Env::get('BOT_OWNER');
        if ($owner !== null && is_numeric($owner) && (int)$owner > 0) {
            $data['owner'] = (int)$owner;
        }
        $logMaxBytes = Env::get('LOG_MAX_BYTES');
        if ($logMaxBytes !== null && is_numeric($logMaxBytes)) {
            $data['log_max_bytes'] = max(0, (int)$logMaxBytes);
        }

        $db = (array)($data['database'] ?? []);
        foreach ([
            'DB_TYPE'    => 'type',
            'DB_FILE'    => 'file',
            'DB_HOST'    => 'host',
            'DB_NAME'    => 'name',
            'DB_USER'    => 'username',
            'DB_PASS'    => 'password',
            'DB_CHARSET' => 'charset',
        ] as $envKey => $dbKey) {
            $val = Env::get($envKey);
            if ($val !== null) {
                $db[$dbKey] = $val;
            }
        }
        $dbPort = Env::get('DB_PORT');
        if ($dbPort !== null && is_numeric($dbPort)) {
            $db['port'] = (int)$dbPort;
        }
        $data['database'] = $db;

        $redis = (array)($data['redis'] ?? []);
        if (Env::get('REDIS_ENABLED') !== null) {
            $redis['enabled'] = Env::bool('REDIS_ENABLED');
        }
        foreach (['REDIS_HOST' => 'host', 'REDIS_PASS' => 'password'] as $envKey => $rKey) {
            $val = Env::get($envKey);
            if ($val !== null) {
                $redis[$rKey] = $val;
            }
        }
        if (Env::get('REDIS_PORT') !== null) {
            $redis['port'] = Env::int('REDIS_PORT', 6379);
        }
        if (Env::get('REDIS_DB') !== null) {
            $redis['database'] = Env::int('REDIS_DB', 0);
        }
        $data['redis'] = $redis;

        $vps = (array)($data['vps'] ?? []);
        if (Env::get('VPS_WEBHOOK_QUEUE') !== null) {
            $vps['webhook_queue'] = Env::bool('VPS_WEBHOOK_QUEUE');
        }
        // bin/worker.php reads vps.auto_backup; without this mapping VPS_AUTO_BACKUP in .env was silently ignored
        if (Env::get('VPS_AUTO_BACKUP') !== null) {
            $vps['auto_backup'] = Env::bool('VPS_AUTO_BACKUP');
        }
        $data['vps'] = $vps;

        return $data;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, mixed $value): mixed
    {
        return $this->data[$key] = $value;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->data;
    }
}
