<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * کش چندسطحی برای VPS و هاست:
 *   1. Redis (در صورت نصب ext-redis و فعال‌سازی + Circuit Breaker در قطعی مقطعی)
 *   2. APCu (کش سریع L1 درون‌حافظه‌ای روی PHP-FPM)
 *   3. جدول cache در دیتابیس
 */
final class Cache
{
    public const int DEFAULT_CIRCUIT_COOLDOWN = 30;

    private readonly string $prefix;
    private readonly string $circuitApcuKey;
    private readonly bool $redisEnabled;
    private readonly int $circuitCooldownSeconds;

    /** @var array<string, mixed> */
    private readonly array $redisConf;

    private ?object $redis = null;
    private int $circuitOpenUntil = 0;

    /** @param array<string, mixed> $redisConf */
    public function __construct(
        private readonly Database $db,
        array $redisConf = [],
        private readonly ?Logger $logger = null,
        int $circuitCooldownSeconds = self::DEFAULT_CIRCUIT_COOLDOWN,
    ) {
        $this->prefix                 = 'ub_' . substr(md5(__DIR__), 0, 8) . ':';
        $this->circuitApcuKey         = $this->prefix . 'redis_cb_until';
        $this->redisConf              = $redisConf;
        $this->redisEnabled           = !empty($redisConf['enabled']);
        $this->circuitCooldownSeconds = max(1, $circuitCooldownSeconds);

        $this->initRedis($redisConf);
    }

    /** @param array<string, mixed> $redisConf */
    private function initRedis(array $redisConf): void
    {
        if (empty($redisConf['enabled']) || !extension_loaded('redis') || !class_exists(\Redis::class)) {
            return;
        }
        if ($this->isRedisCircuitOpen()) {
            return;
        }
        try {
            $r = new \Redis();
            $host = (string)($redisConf['host'] ?? '127.0.0.1');
            $port = (int)($redisConf['port'] ?? 6379);
            if ($r->connect($host, $port, 1.5)) {
                $pass = (string)($redisConf['password'] ?? '');
                if ($pass !== '') {
                    $r->auth($pass);
                }
                $dbIdx = (int)($redisConf['database'] ?? 0);
                if ($dbIdx > 0) {
                    $r->select($dbIdx);
                }
                $this->redis = $r;
                $this->circuitOpenUntil = 0;
            } else {
                $this->tripRedisCircuit("connect returned false ({$host}:{$port})");
            }
        } catch (\Throwable $e) {
            $this->redis = null;
            $this->tripRedisCircuit('connect: ' . $e->getMessage());
        }
    }

    public function setRedisClientForTesting(?object $client): void
    {
        $this->redis = $client;
        $this->circuitOpenUntil = 0;
        if ($this->hasApcu()) {
            @apcu_delete($this->circuitApcuKey);
        }
    }

    public function isRedisCircuitOpen(): bool
    {
        $now = time();
        if ($this->circuitOpenUntil > $now) {
            return true;
        }
        if ($this->hasApcu()) {
            $ok = false;
            $until = (int)apcu_fetch($this->circuitApcuKey, $ok);
            if ($ok && $until > $now) {
                $this->circuitOpenUntil = $until;
                return true;
            }
        }
        return false;
    }

    public function redisCooldownRemaining(): int
    {
        if (!$this->isRedisCircuitOpen()) {
            return 0;
        }
        return max(0, $this->circuitOpenUntil - time());
    }

    public function tripRedisCircuit(string $reason = '', ?int $cooldownSeconds = null): void
    {
        $ttl = max(1, $cooldownSeconds ?? $this->circuitCooldownSeconds);
        $until = time() + $ttl;
        $alreadyOpen = $this->circuitOpenUntil > time();
        $this->circuitOpenUntil = $until;

        if ($this->redis !== null && class_exists(\Redis::class) && $this->redis instanceof \Redis) {
            $this->redis = null;
        }
        if ($this->hasApcu()) {
            @apcu_store($this->circuitApcuKey, $until, $ttl);
        }
        if (!$alreadyOpen) {
            $detail = $reason !== '' ? $reason : 'unknown error';
            $this->logger?->warnThrottled('redis_circuit', "redis circuit opened ({$ttl}s): {$detail}", $ttl);
        }
    }

    public function resetRedisCircuit(): void
    {
        $this->circuitOpenUntil = 0;
        if ($this->hasApcu()) {
            @apcu_delete($this->circuitApcuKey);
        }
    }

    public function isRedisEnabled(): bool
    {
        return $this->redisEnabled;
    }

    public function hasRedis(): bool
    {
        return $this->activeRedis() !== null;
    }

    public function hasApcu(): bool
    {
        return function_exists('apcu_enabled') && apcu_enabled();
    }

    public function redisClient(): ?\Redis
    {
        $client = $this->activeRedis();
        return (class_exists(\Redis::class) && $client instanceof \Redis) ? $client : null;
    }

    public function pingRedis(): bool
    {
        $client = $this->activeRedis();
        if ($client === null) {
            return false;
        }
        try {
            $res = $client->ping();
            return $res === true || $res === '+PONG' || $res === 'PONG';
        } catch (\Throwable $e) {
            $this->tripRedisCircuit('ping: ' . $e->getMessage());
            return false;
        }
    }

    private function activeRedis(): ?object
    {
        if ($this->isRedisCircuitOpen()) {
            return null;
        }
        if ($this->redis === null && $this->redisEnabled && $this->circuitOpenUntil > 0) {
            $this->circuitOpenUntil = 0;
            $this->initRedis($this->redisConf);
        }
        return $this->redis;
    }

    public function get(string $key): ?string
    {
        $redis = $this->activeRedis();
        if ($redis !== null) {
            try {
                $val = $redis->get($this->prefix . $key);
                if ($val !== false && $val !== null) {
                    return (string)$val;
                }
            } catch (\Throwable $e) {
                $this->tripRedisCircuit('get: ' . $e->getMessage());
            }
        }

        if ($this->hasApcu()) {
            $ok = false;
            $val = apcu_fetch($this->prefix . $key, $ok);
            if ($ok) {
                return (string)$val;
            }
        }

        $row = $this->db->first('cache', ['value', 'expires'], ['key' => $key]);
        if ($row === null) {
            return null;
        }
        $ttl = (int)$row['expires'] - time();
        if ($ttl < 0) {
            $this->db->delete('cache', ['key' => $key]);
            return null;
        }
        $val = (string)$row['value'];
        if ($this->hasApcu() && $ttl > 0) {
            @apcu_store($this->prefix . $key, $val, $ttl);
        }
        return $val;
    }

    public function set(string $key, string $value, int $ttlSeconds): void
    {
        $redis = $this->activeRedis();
        if ($redis !== null && $ttlSeconds > 0) {
            try {
                $redis->setex($this->prefix . $key, $ttlSeconds, $value);
                return;
            } catch (\Throwable $e) {
                $this->tripRedisCircuit('set: ' . $e->getMessage());
            }
        }

        $expires = time() + $ttlSeconds;
        $sql = $this->db->driver() === 'mysql'
            ? 'INSERT INTO `cache` (`key`, `value`, `expires`) VALUES (:k, :v, :e) '
              . 'ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `expires` = VALUES(`expires`)'
            : 'INSERT INTO `cache` (`key`, `value`, `expires`) VALUES (:k, :v, :e) '
              . 'ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`, `expires` = excluded.`expires`';
        $this->db->query($sql, [':k' => $key, ':v' => $value, ':e' => $expires]);

        if ($this->hasApcu() && $ttlSeconds > 0) {
            @apcu_store($this->prefix . $key, $value, $ttlSeconds);
        }
    }

    /** افزایش شمارنده با TTL (مناسب Rate-Limit و آنتی‌اسپم تشدیدی) */
    public function increment(string $key, int $ttlSeconds = 60): int
    {
        $ttl = max(1, $ttlSeconds);
        $redis = $this->activeRedis();
        if ($redis !== null) {
            try {
                $rk = $this->prefix . $key;
                $val = (int)$redis->incr($rk);
                if ($val === 1) {
                    $redis->expire($rk, $ttl);
                }
                return $val;
            } catch (\Throwable $e) {
                $this->tripRedisCircuit('increment: ' . $e->getMessage());
            }
        }

        $now = time();
        $exp = $now + $ttl;
        if ($this->db->driver() === 'mysql') {
            $this->db->query(
                'INSERT INTO `cache` (`key`, `value`, `expires`) VALUES (:k, \'1\', :e) '
                . 'ON DUPLICATE KEY UPDATE `value` = CAST(IF(`expires` >= :now, CAST(`value` AS UNSIGNED) + 1, 1) AS CHAR), '
                . '`expires` = IF(`expires` >= :now2, `expires`, :e2)',
                [':k' => $key, ':e' => $exp, ':now' => $now, ':now2' => $now, ':e2' => $exp]
            );
        } else {
            $this->db->query(
                'INSERT INTO `cache` (`key`, `value`, `expires`) VALUES (:k, \'1\', :e) '
                . 'ON CONFLICT(`key`) DO UPDATE SET '
                . '`value` = CAST(CASE WHEN `cache`.`expires` >= :now THEN (CAST(`cache`.`value` AS INTEGER) + 1) ELSE 1 END AS TEXT), '
                . '`expires` = CASE WHEN `cache`.`expires` >= :now2 THEN `cache`.`expires` ELSE excluded.`expires` END',
                [':k' => $key, ':e' => $exp, ':now' => $now, ':now2' => $now]
            );
        }

        $current = (int)$this->db->fetchColumn('SELECT `value` FROM `cache` WHERE `key` = :k LIMIT 1', [':k' => $key]);
        if ($this->hasApcu()) {
            @apcu_store($this->prefix . $key, (string)$current, $ttl);
        }
        return max(1, $current);
    }

    public function forget(string $key): void
    {
        $redis = $this->activeRedis();
        if ($redis !== null) {
            try {
                $redis->del($this->prefix . $key);
            } catch (\Throwable $e) {
                $this->tripRedisCircuit('forget: ' . $e->getMessage());
            }
        }
        $this->db->delete('cache', ['key' => $key]);
        if ($this->hasApcu()) {
            @apcu_delete($this->prefix . $key);
        }
    }

    public function deleteByPrefix(string $prefix): void
    {
        if ($prefix === '') {
            return;
        }
        $redis = $this->activeRedis();
        if ($redis !== null) {
            try {
                $it = null;
                $pattern = $this->prefix . $prefix . '*';
                while ($keys = $redis->scan($it, $pattern, 200)) {
                    if ($keys !== []) {
                        $redis->del($keys);
                    }
                }
            } catch (\Throwable $e) {
                $this->tripRedisCircuit('deleteByPrefix: ' . $e->getMessage());
            }
        }
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $prefix);
        $this->db->query("DELETE FROM cache WHERE `key` LIKE :prefix ESCAPE '!'", [
            ':prefix' => $escaped . '%',
        ]);
        if ($this->hasApcu() && class_exists('APCUIterator')) {
            $pattern = '/^' . preg_quote($this->prefix . $prefix, '/') . '/';
            @apcu_delete(new \APCUIterator($pattern));
        }
    }

    public function prune(): void
    {
        $this->db->delete('cache', ['expires[<]' => time()]);
    }
}
