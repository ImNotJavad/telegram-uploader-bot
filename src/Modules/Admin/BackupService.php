<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\Database;

/**
 * سرویس تولید نسخه پشتیبان SQL فشرده (.sql.gz) با PDO خالص (سازگار با MySQL و SQLite)
 */
final class BackupService
{
    public function __construct(
        private readonly Database $db,
    ) {}

    /** ساخت فایل بکاپ فشرده به صورت استریم در پوشه temp و بازگرداندن مسیر آن */
    public function createCompressedDump(): string
    {
        $path = sys_get_temp_dir() . '/uploderbot_backup_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.sql.gz';
        if (function_exists('gzopen')) {
            $gz = @gzopen($path, 'wb6');
            if ($gz !== false) {
                try {
                    $this->writeSqlDump(static function (string $chunk) use ($gz): void {
                        gzwrite($gz, $chunk);
                    });
                } finally {
                    gzclose($gz);
                }
                return $path;
            }
        }

        $sql = $this->generateSqlDump();
        $gzData = function_exists('gzencode') ? gzencode($sql, 6) : false;
        file_put_contents($path, $gzData !== false ? $gzData : $sql);
        return $path;
    }

    public function generateSqlDump(): string
    {
        $tmp = fopen('php://temp', 'r+b');
        if ($tmp === false) {
            throw new \RuntimeException('Unable to open php://temp for SQL dump.');
        }
        try {
            $this->writeSqlDump(static function (string $chunk) use ($tmp): void {
                fwrite($tmp, $chunk);
            });
            rewind($tmp);
            return (string)stream_get_contents($tmp);
        } finally {
            fclose($tmp);
        }
    }

    /** @param callable(string): void $write */
    private function writeSqlDump(callable $write): void
    {
        $pdo = $this->db->pdo();
        $driver = $this->db->driver();
        $tables = $this->listTables($driver);

        $write("-- uploderbot SQL Backup\n");
        $write('-- Driver: ' . $driver . "\n");
        $write('-- Generated: ' . date('Y-m-d H:i:s') . "\n\n");

        if ($driver === 'mysql') {
            $write("SET FOREIGN_KEY_CHECKS=0;\n");
        }

        foreach ($tables as $table) {
            if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table) !== 1) {
                continue;
            }
            $write("-- Table: `{$table}`\n");
            foreach ($this->getTableDdlStatements($driver, $table) as $ddl) {
                $write($ddl . "\n");
            }

            if ($table === 'cache') {
                $write("-- Skipped transient rows for `cache`\n\n");
                continue;
            }

            $selectSql = $table === 'jobs'
                ? "SELECT * FROM `jobs` WHERE `status` != 'done'"
                : "SELECT * FROM `{$table}`";
            $stmt = $this->db->query($selectSql);
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                if (!is_array($row) || $row === []) {
                    continue;
                }
                $cols = [];
                $vals = [];
                foreach ($row as $col => $val) {
                    $safeCol = str_replace('`', '``', (string)$col);
                    $cols[] = "`{$safeCol}`";
                    if ($val === null) {
                        $vals[] = 'NULL';
                    } elseif (is_int($val) || is_float($val)) {
                        $vals[] = (string)$val;
                    } else {
                        $vals[] = $pdo->quote((string)$val);
                    }
                }
                $write("INSERT INTO `{$table}` (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n");
            }
            $write("\n");
        }

        if ($driver === 'mysql') {
            $write("SET FOREIGN_KEY_CHECKS=1;\n");
        }
    }

    /** @return array<int, string> */
    private function getTableDdlStatements(string $driver, string $table): array
    {
        $ddls = [];
        if ($driver === 'sqlite') {
            $tbl = $this->db->fetchOne(
                "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = :t",
                [':t' => $table]
            );
            $createSql = is_array($tbl) ? trim((string)($tbl['sql'] ?? '')) : '';
            if ($createSql !== '') {
                $createSql = (string)preg_replace(
                    '/^CREATE\s+TABLE\s+(?!IF\s+NOT\s+EXISTS)/i',
                    'CREATE TABLE IF NOT EXISTS ',
                    $createSql
                );
                $ddls[] = rtrim($createSql, ';') . ';';
            }
            $indexes = $this->db->fetchAll(
                "SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = :t AND sql IS NOT NULL",
                [':t' => $table]
            );
            foreach ($indexes as $idxRow) {
                $idxSql = trim((string)($idxRow['sql'] ?? ''));
                if ($idxSql === '') {
                    continue;
                }
                $idxSql = (string)preg_replace(
                    '/^CREATE\s+(UNIQUE\s+)?INDEX\s+(?!IF\s+NOT\s+EXISTS)/i',
                    'CREATE $1INDEX IF NOT EXISTS ',
                    $idxSql
                );
                $ddls[] = rtrim($idxSql, ';') . ';';
            }
            return $ddls;
        }

        $row = $this->db->query("SHOW CREATE TABLE `{$table}`")->fetch(\PDO::FETCH_NUM);
        $createSql = is_array($row) ? trim((string)($row[1] ?? '')) : '';
        if ($createSql !== '') {
            $createSql = (string)preg_replace(
                '/^CREATE\s+TABLE\s+(?!IF\s+NOT\s+EXISTS)/i',
                'CREATE TABLE IF NOT EXISTS ',
                $createSql
            );
            $ddls[] = rtrim($createSql, ';') . ';';
        }
        return $ddls;
    }

    /** @return array<int, string> */
    private function listTables(string $driver): array
    {
        if ($driver === 'sqlite') {
            $rows = $this->db->fetchAll(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name ASC"
            );
            return array_map(static fn (array $r): string => (string)$r['name'], $rows);
        }
        $rows = $this->db->query('SHOW TABLES')->fetchAll(\PDO::FETCH_NUM);
        return array_map(static fn (array $r): string => (string)($r[0] ?? ''), $rows);
    }
}
