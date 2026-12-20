<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * ریپازیتوری تنظیمات (جدول settings)
 */
final class Settings
{
    /** @var array<string, mixed> */
    private array $row = [];

    /** @param array<string, mixed> $defaults */
    public function __construct(
        private readonly Database $db,
        private readonly array $defaults = [],
        private readonly ?Cache $cache = null,
    ) {
        $this->load();
    }

    public function load(bool $fresh = false): void
    {
        $useFastCache = !$fresh && $this->cache !== null && ($this->cache->hasRedis() || $this->cache->hasApcu());
        if ($useFastCache) {
            $cached = $this->cache->get('settings:row');
            if ($cached !== null && $cached !== '') {
                $decoded = json_decode($cached, true);
                if (is_array($decoded) && $decoded !== []) {
                    $this->row = $decoded;
                    return;
                }
            }
        }

        $row = $this->db->first('settings', '*', ['id' => 1]);
        if ($row === null) {
            $insert = array_merge([
                'id'        => 1,
                'status'    => 'on',
                'del_mode'  => 'off',
                'del_time'  => 30,
                'top_limit' => 20,
            ], $this->defaults, ['id' => 1]);
            $this->db->insert('settings', $insert);
            $row = $this->db->first('settings', '*', ['id' => 1]) ?? [];
        }
        $this->row = $row;
        if ($this->cache !== null && ($this->cache->hasRedis() || $this->cache->hasApcu()) && $row !== []) {
            $this->cache->set('settings:row', (string)json_encode($row, JSON_UNESCAPED_UNICODE), 5);
        }
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->row;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->row[$key] ?? null;
        return ($value === null || $value === '') ? $default : $value;
    }

    public function flag(string $key, bool $default = false): bool
    {
        $value = $this->row[$key] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }
        if (is_int($value)) {
            return $value === 1;
        }
        return in_array(strtolower((string)$value), ['on', 'yes', '1', 'true'], true);
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->row[$key] ?? null;
        return ($value === null || $value === '') ? $default : (int)$value;
    }

    /** @param array<string, mixed> $data */
    public function set(array $data): bool
    {
        $ok = $this->db->update('settings', $data, ['id' => 1]);
        if ($this->row !== []) {
            foreach ($data as $k => $v) {
                $this->row[$k] = $v;
            }
            if ($this->cache !== null && ($this->cache->hasRedis() || $this->cache->hasApcu())) {
                $this->cache->set('settings:row', (string)json_encode($this->row, JSON_UNESCAPED_UNICODE), 5);
            }
        } else {
            $this->cache?->forget('settings:row');
            $this->load(true);
        }
        return $ok;
    }
}
