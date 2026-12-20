<?php
declare(strict_types=1);

namespace Uploderbot\Shared;

/**
 * چندزبانه‌سازی کامل ربات (بارگذاری config/lang/{fa,en}.php + ابزارهای تطبیق دکمه و جهت متن)
 */
final class Lang
{
    /** @var array<string, array<string, string>> */
    private static array $cache = [];

    public static function normalize(string $lang): string
    {
        return $lang === 'en' ? 'en' : 'fa';
    }

    public static function isRtl(string $lang): bool
    {
        return self::normalize($lang) !== 'en';
    }

    public static function direction(string $lang): string
    {
        return self::isRtl($lang) ? 'rtl' : 'ltr';
    }

    /** @param array<string, string|int|float> $vars */
    public static function t(string $key, string $lang = 'fa', array $vars = []): string
    {
        $l = self::normalize($lang);
        $text = self::load($l)[$key] ?? self::load('fa')[$key] ?? $key;
        foreach ($vars as $k => $v) {
            $text = str_replace('{' . $k . '}', (string)$v, $text);
        }
        return $text;
    }

    /**
     * برگرداندن تمام ترجمه‌های یک کلید (فارسی + انگلیسی) برای ثبت دکمه‌ها در Router
     * @return list<string>
     */
    public static function all(string $key): array
    {
        $vals = [self::t($key, 'fa'), self::t($key, 'en')];
        return array_values(array_unique(array_filter(
            array_map('trim', $vals),
            static fn (string $v): bool => $v !== ''
        )));
    }

    /** بررسی تطابق ورودی کاربر با هر یک از ترجمه‌های یک کلید دکمه */
    public static function matches(string $input, string $key): bool
    {
        $clean = Bidi::strip($input);
        return in_array($clean, self::all($key), true);
    }

    /** @return list<string> فهرست کلیدهای تعریف‌شده برای یک زبان (برای تست تطابق ۱:۱) */
    public static function keys(string $lang = 'fa'): array
    {
        return array_keys(self::load(self::normalize($lang)));
    }

    public static function resetCache(): void
    {
        self::$cache = [];
    }

    /** @return array<string, string> */
    private static function load(string $lang): array
    {
        if (isset(self::$cache[$lang])) {
            return self::$cache[$lang];
        }
        $root = defined('UPLODERBOT_ROOT') ? UPLODERBOT_ROOT : dirname(__DIR__, 2);
        $file = $root . '/config/lang/' . $lang . '.php';
        $loaded = is_file($file) ? require $file : [];
        return self::$cache[$lang] = is_array($loaded) ? $loaded : [];
    }
}
