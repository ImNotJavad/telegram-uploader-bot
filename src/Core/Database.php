<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * لایه دیتابیس خالص PDO (بدون Medoo)
 *
 * از MySQL (تولید VPS) و SQLite (تست/محلی) با Prepared Statements کامل
 * و اعتبارسنجی سخت‌گیرانه نام جداول و ستون‌ها پشتیبانی می‌کند.
 */
final class Database
{
    private ?\PDO $pdo = null;
    private string $driver = 'mysql';

    /** @param array<string, mixed> $dbConf */
    public function __construct(
        private readonly array $dbConf,
    ) {
        $this->connect();
    }

    private function connect(): void
    {
        $type = (string)($this->dbConf['type'] ?? 'mysql');
        $this->driver = $type === 'sqlite' ? 'sqlite' : 'mysql';

        $options = [
            \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        if (!empty($this->dbConf['persistent']) && $this->driver === 'mysql') {
            $options[\PDO::ATTR_PERSISTENT] = true;
        }

        if ($this->driver === 'sqlite') {
            $file = (string)($this->dbConf['file'] ?? ':memory:');
            if ($file !== ':memory:' && !is_dir(dirname($file))) {
                @mkdir(dirname($file), 0755, true);
            }
            $this->pdo = new \PDO('sqlite:' . $file, null, null, $options);
            try {
                $this->pdo->exec('PRAGMA busy_timeout = 5000');
                $this->pdo->exec('PRAGMA foreign_keys = ON');
                if ($file !== ':memory:') {
                    $this->pdo->exec('PRAGMA journal_mode = WAL');
                }
                $this->pdo->exec('PRAGMA synchronous = NORMAL');
                $this->pdo->exec('PRAGMA temp_store = MEMORY');
                $this->pdo->exec('PRAGMA cache_size = -16000');
            } catch (\Throwable) {
                // نادیده گرفته می‌شود
            }
            return;
        }

        $host    = (string)($this->dbConf['host'] ?? 'localhost');
        $port    = (int)($this->dbConf['port'] ?? 3306);
        $name    = (string)($this->dbConf['name'] ?? '');
        $charset = (string)($this->dbConf['charset'] ?? 'utf8mb4');
        $dsn     = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";

        $this->pdo = new \PDO(
            $dsn,
            (string)($this->dbConf['username'] ?? ''),
            (string)($this->dbConf['password'] ?? ''),
            $options
        );
    }

    /** اطمینان از زنده بودن اتصال دیتابیس (مفید برای دیمون worker.php و poll.php) */
    public function ensureConnected(): void
    {
        try {
            if ($this->pdo === null) {
                $this->connect();
                return;
            }
            $this->pdo->query('SELECT 1');
        } catch (\Throwable) {
            $this->connect();
        }
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function pdo(): \PDO
    {
        if ($this->pdo === null) {
            $this->connect();
        }
        assert($this->pdo !== null);
        return $this->pdo;
    }

    /** اجرای تراکنش امن */
    public function transaction(callable $callback): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $result = $callback($this);
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function lastInsertId(): int
    {
        return (int)$this->pdo()->lastInsertId();
    }

    /** @param array<int|string, mixed> $bindings */
    public function query(string $statement, array $bindings = []): \PDOStatement
    {
        $stmt = $this->pdo()->prepare($statement);
        $stmt->execute($bindings);
        return $stmt;
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $statement, array $bindings = []): ?array
    {
        $row = $this->query($statement, $bindings)->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<int|string, mixed> $bindings
     * @return array<int, array<string, mixed>>
     */
    public function fetchAll(string $statement, array $bindings = []): array
    {
        $rows = $this->query($statement, $bindings)->fetchAll(\PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /** @param array<int|string, mixed> $bindings */
    public function fetchColumn(string $statement, array $bindings = []): mixed
    {
        return $this->query($statement, $bindings)->fetchColumn();
    }

    /**
     * انتخاب ردیف‌ها (در صورت ارسال نام یک ستون رشته‌ای، آرایه اسکالر برمی‌گردد)
     * @param string|array<int, string> $columns
     * @param array<string, mixed>|null $where
     * @return array<int, mixed>
     */
    public function select(string $table, string|array $columns, ?array $where = null): array
    {
        $tableSql = $this->quoteIdent($table);
        $scalar = is_string($columns) && $columns !== '*';
        $colsSql = $this->formatColumns($columns);

        $params = [];
        $suffix = $this->buildWhereAndClauses($where ?? [], $params);
        $stmt = $this->query("SELECT {$colsSql} FROM {$tableSql}{$suffix}", $params);

        return $scalar
            ? ($stmt->fetchAll(\PDO::FETCH_COLUMN) ?: [])
            : ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: []);
    }

    /**
     * واکشی اولین ردیف
     * @param string|array<int, string> $columns
     * @param array<string, mixed> $where
     * @return array<string, mixed>|null
     */
    public function first(string $table, string|array $columns, array $where): ?array
    {
        $where['LIMIT'] = 1;
        $cols = is_string($columns) && $columns !== '*' ? [$columns] : $columns;
        $rows = $this->select($table, $cols, $where);
        $first = $rows[0] ?? null;
        return is_array($first) ? $first : null;
    }

    /** @param array<string, mixed> $data */
    public function insert(string $table, array $data): bool
    {
        if ($data === []) {
            throw new \InvalidArgumentException("Database::insert خالی است برای جدول {$table}");
        }
        $tableSql = $this->quoteIdent($table);
        $cols = [];
        $placeholders = [];
        $params = [];
        foreach ($data as $col => $val) {
            $cols[] = $this->quoteIdent((string)$col);
            $placeholders[] = '?';
            $params[] = $val;
        }
        $sql = 'INSERT INTO ' . $tableSql . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $placeholders) . ')';
        $this->query($sql, $params);
        return true;
    }

    /**
     * به‌روزرسانی ردیف‌ها (پشتیبانی از عملگرهای صریح col[+] و col[-])
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where
     */
    public function update(string $table, array $data, array $where): bool
    {
        if ($data === [] || $where === []) {
            throw new \InvalidArgumentException("Database::update نیاز به داده و شرط غیرخالی دارد ({$table})");
        }
        $tableSql = $this->quoteIdent($table);
        $sets = [];
        $params = [];

        foreach ($data as $key => $val) {
            $keyStr = (string)$key;
            if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\[([+-])\]$/', $keyStr, $m) === 1) {
                $col = $this->quoteIdent($m[1]);
                $op = $m[2];
                $sets[] = "{$col} = {$col} {$op} ?";
                $params[] = (int)$val;
                continue;
            }
            $col = $this->quoteIdent($keyStr);
            $sets[] = "{$col} = ?";
            $params[] = $val;
        }

        $suffix = $this->buildWhereAndClauses($where, $params, allowOrderLimit: false);
        $this->query("UPDATE {$tableSql} SET " . implode(', ', $sets) . $suffix, $params);
        return true;
    }

    /** @param array<string, mixed> $where */
    public function delete(string $table, array $where): bool
    {
        if ($where === []) {
            throw new \InvalidArgumentException("Database::delete بدون شرط مجاز نیست ({$table})");
        }
        $tableSql = $this->quoteIdent($table);
        $params = [];
        $suffix = $this->buildWhereAndClauses($where, $params, allowOrderLimit: false);
        $this->query("DELETE FROM {$tableSql}{$suffix}", $params);
        return true;
    }

    /** @param array<string, mixed>|null $where */
    public function count(string $table, ?array $where = null): int
    {
        $tableSql = $this->quoteIdent($table);
        $params = [];
        $suffix = $this->buildWhereAndClauses($where ?? [], $params, allowOrderLimit: false);
        return (int)$this->fetchColumn("SELECT COUNT(*) FROM {$tableSql}{$suffix}", $params);
    }

    public function close(): void
    {
        $this->pdo = null;
    }

    // ================== سازنده ایمن SQL ==================

    /** @param string|array<int, string> $columns */
    private function formatColumns(string|array $columns): string
    {
        if ($columns === '*') {
            return '*';
        }
        if (is_string($columns)) {
            return $this->quoteIdent($columns);
        }
        if ($columns === []) {
            throw new \InvalidArgumentException('لیست ستون‌ها خالی است');
        }
        return implode(', ', array_map(fn (string $c): string => $this->quoteIdent($c), $columns));
    }

    /**
     * @param array<string, mixed> $where
     * @param array<int, mixed> $params
     */
    private function buildWhereAndClauses(array $where, array &$params, bool $allowOrderLimit = true): string
    {
        $orderSql = '';
        $limitSql = '';

        if ($allowOrderLimit && isset($where['ORDER'])) {
            $order = $where['ORDER'];
            unset($where['ORDER']);
            if (is_array($order) && $order !== []) {
                $parts = [];
                foreach ($order as $col => $dir) {
                    $direction = strtoupper((string)$dir) === 'DESC' ? 'DESC' : 'ASC';
                    $parts[] = $this->quoteIdent((string)$col) . ' ' . $direction;
                }
                $orderSql = ' ORDER BY ' . implode(', ', $parts);
            }
        }

        if ($allowOrderLimit && isset($where['LIMIT'])) {
            $limit = $where['LIMIT'];
            unset($where['LIMIT']);
            if (is_array($limit) && count($limit) === 2) {
                $offset = max(0, (int)$limit[0]);
                $count  = max(0, (int)$limit[1]);
                $limitSql = " LIMIT {$count} OFFSET {$offset}";
            } elseif (is_int($limit) || is_numeric($limit)) {
                $limitSql = ' LIMIT ' . max(0, (int)$limit);
            } else {
                throw new \InvalidArgumentException('فرمت LIMIT نامعتبر است');
            }
        }

        $conditions = [];
        foreach ($where as $rawKey => $val) {
            $keyStr = (string)$rawKey;
            if ($keyStr === 'ORDER' || $keyStr === 'LIMIT') {
                throw new \InvalidArgumentException("بند {$keyStr} در این متد پشتیبانی نمی‌شود");
            }
            if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)(?:\[(>=|<=|!|>|<)\])?$/', $keyStr, $m) !== 1) {
                throw new \InvalidArgumentException("کلید شرط SQL نامعتبر: {$keyStr}");
            }
            $col = $this->quoteIdent($m[1]);
            $op  = $m[2] ?? '=';

            if ($val === null) {
                $conditions[] = match ($op) {
                    '='     => "{$col} IS NULL",
                    '!'     => "{$col} IS NOT NULL",
                    default => throw new \InvalidArgumentException("عملگر {$op} برای NULL مجاز نیست"),
                };
                continue;
            }

            if (is_array($val)) {
                if ($val === []) {
                    $conditions[] = $op === '!' ? '1 = 1' : '1 = 0';
                    continue;
                }
                $placeholders = implode(', ', array_fill(0, count($val), '?'));
                foreach ($val as $item) {
                    $params[] = $item;
                }
                $conditions[] = match ($op) {
                    '='     => "{$col} IN ({$placeholders})",
                    '!'     => "{$col} NOT IN ({$placeholders})",
                    default => throw new \InvalidArgumentException("عملگر {$op} برای آرایه مجاز نیست"),
                };
                continue;
            }

            $sqlOp = match ($op) {
                '!' => '!=',
                default => $op,
            };
            $conditions[] = "{$col} {$sqlOp} ?";
            $params[] = $val;
        }

        $whereSql = $conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '';
        return $whereSql . $orderSql . $limitSql;
    }

    private function quoteIdent(string $name): string
    {
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name) !== 1) {
            throw new \InvalidArgumentException("شناسه SQL نامعتبر: {$name}");
        }
        return "`{$name}`";
    }
}
