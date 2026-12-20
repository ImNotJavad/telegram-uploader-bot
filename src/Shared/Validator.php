<?php
declare(strict_types=1);

namespace Uploderbot\Shared;

/**
 * اعتبارسنجی سخت‌گیرانه ورودی‌ها برای پایداری در بار کاری بالا
 */
final class Validator
{
    public static function isValidBundleCode(string $code): bool
    {
        return preg_match('/^[A-Za-z0-9]{4,16}$/', $code) === 1;
    }

    public static function isValidPositiveInt(string $raw, int $max = PHP_INT_MAX): bool
    {
        return ctype_digit($raw) && (int)$raw > 0 && (int)$raw <= $max;
    }

    public static function isValidNonNegInt(string $raw, int $max = PHP_INT_MAX): bool
    {
        return ctype_digit($raw) && (int)$raw >= 0 && (int)$raw <= $max;
    }

    /**
     * بررسی معتبر بودن آیدی کانال/گروه (@username یا عدد مثل -1001234567890)
     */
    public static function normalizeChatTarget(string $raw): ?string
    {
        $trimmed = trim($raw);
        if (preg_match('/^@[A-Za-z0-9_]{4,64}$/', $trimmed) === 1) {
            return $trimmed;
        }
        if (preg_match('/^-100\d{5,20}$/', $trimmed) === 1) {
            return $trimmed;
        }
        if (preg_match('/^\d{5,20}$/', $trimmed) === 1) {
            return '-100' . $trimmed;
        }
        return null;
    }

    public static function escapeHtml(string $text, int $maxLen = 0): string
    {
        $s = $maxLen > 0 ? mb_substr($text, 0, $maxLen) : $text;
        return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
