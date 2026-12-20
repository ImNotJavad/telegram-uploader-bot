<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * بارگذار سبک فایل .env بدون وابستگی خارجی
 */
final class Env
{
    /** @var array<string, string> */
    private static array $values = [];

    public static function loadFile(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $eqPos));
            if ($key === '') {
                continue;
            }
            $val = trim(substr($trimmed, $eqPos + 1));
            $len = strlen($val);
            if ($len >= 2 && (
                ($val[0] === '"' && $val[$len - 1] === '"')
                || ($val[0] === "'" && $val[$len - 1] === "'")
            )) {
                $val = substr($val, 1, -1);
            }
            self::$values[$key] = $val;
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $sys = getenv($key);
        if ($sys !== false && $sys !== '') {
            return $sys;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string)$_ENV[$key];
        }
        if (isset(self::$values[$key]) && self::$values[$key] !== '') {
            return self::$values[$key];
        }
        return $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $val = self::get($key);
        if ($val === null) {
            return $default;
        }
        return in_array(strtolower($val), ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $val = self::get($key);
        return ($val !== null && is_numeric($val)) ? (int)$val : $default;
    }

    public static function reset(): void
    {
        self::$values = [];
    }
}
