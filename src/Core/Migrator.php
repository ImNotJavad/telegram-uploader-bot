<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * اجراکننده مایگریشن‌های دیتابیس (idempotent و شماره‌دار)
 */
final class Migrator
{
    public function __construct(
        private readonly Database $db,
        private readonly Logger $logger,
    ) {
        $this->ensureTable();
    }

    private function ensureTable(): void
    {
        $this->db->query("
            CREATE TABLE IF NOT EXISTS migrations (
                version INT NOT NULL PRIMARY KEY,
                ran_at  INT NOT NULL
            )
        ");
    }

    public function currentVersion(): int
    {
        $row = $this->db->fetchOne('SELECT MAX(version) AS v FROM migrations');
        return (int)($row['v'] ?? 0);
    }

    /**
     * بارگذاری خودکار فایل‌های مایگریشن از پوشه database/migrations (الگوی NNN_*.php)
     *
     * @return array<int, callable|string>
     */
    public static function loadDirectory(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $files = glob($dir . '/*.php') ?: [];
        $migrations = [];
        foreach ($files as $file) {
            if (preg_match('/^(\d+)_/', basename($file), $m) !== 1) {
                continue;
            }
            $version = (int)$m[1];
            $mig = require $file;
            if (is_callable($mig) || is_string($mig)) {
                $migrations[$version] = $mig;
            }
        }
        ksort($migrations);
        return $migrations;
    }

    /**
     * @param array<int, callable|string> $migrations
     * @return array<int, int>
     */
    public function pending(array $migrations): array
    {
        $current = $this->currentVersion();
        $pending = [];
        foreach (array_keys($migrations) as $version) {
            if ((int)$version > $current) {
                $pending[] = (int)$version;
            }
        }
        sort($pending);
        return $pending;
    }

    /**
     * @param array<int, callable|string> $migrations
     * @return array<int, int>
     */
    public function run(array $migrations): array
    {
        $applied = [];
        foreach ($this->pending($migrations) as $version) {
            $definition = $migrations[$version];
            $this->logger->info("migration {$version}: running");
            try {
                if (is_callable($definition)) {
                    $definition($this->db);
                } elseif (is_string($definition)) {
                    $this->db->query($definition);
                }
                $this->db->insert('migrations', ['version' => $version, 'ran_at' => time()]);
                $applied[] = $version;
                $this->logger->info("migration {$version}: ok");
            } catch (\Throwable $e) {
                $this->logger->exception($e);
                $this->logger->error("migration {$version} FAILED — اجرای مایگریشن‌های بعدی متوقف شد");
                break;
            }
        }
        return $applied;
    }
}
