<?php
declare(strict_types=1);

namespace Uploderbot\Shared;

/**
 * بارگذار تنبل تاریخ و زمان شمسی (jdf.php فقط در صورت نیاز واقعی لود می‌شود)
 */
final class Jalali
{
    private static bool $loaded = false;

    public static function ensureLoaded(): void
    {
        if (!self::$loaded && !function_exists('jdate')) {
            require_once __DIR__ . '/jdf.php';
        }
        self::$loaded = true;
    }

    public static function isLoaded(): bool
    {
        return self::$loaded || function_exists('jdate');
    }

    public static function date(
        string $format,
        int|string $timestamp = '',
        string $none = '',
        string $timeZone = 'Asia/Tehran',
        string $trNum = 'en',
    ): string {
        self::ensureLoaded();
        return (string)jdate($format, $timestamp, $none, $timeZone, $trNum);
    }

    public static function mktime(
        int|string $hour = '',
        int|string $minute = '',
        int|string $second = '',
        int|string $month = '',
        int|string $day = '',
        int|string $year = '',
        string $none = '',
        string $timeZone = 'Asia/Tehran',
    ): int {
        self::ensureLoaded();
        return (int)jmktime($hour, $minute, $second, $month, $day, $year, $none, $timeZone);
    }
}
