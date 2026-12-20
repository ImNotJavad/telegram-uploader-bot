<?php
declare(strict_types=1);

namespace Uploderbot\Shared;

use Uploderbot\Shared\Enums\MediaType;

/**
 * ابزارهای متنی عمومی
 */
final class TextHelper
{
    public static function fillPlaceholders(
        string $text,
        int $userId,
        ?string $firstName,
        string $date,
        string $time,
        string $botUsername,
    ): string {
        $safeName = htmlspecialchars($firstName ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return str_replace(
            ['{NAME}', '{DATE}', '{TIME}', '{BOTUSER}', '{ID}'],
            [$safeName, $date, $time, $botUsername, (string)$userId],
            $text
        );
    }

    public static function humanSize(int|string $bytes): string
    {
        $size = (int)$bytes;
        if ($size <= 0) {
            return '0B';
        }
        $units = ['', 'K', 'M', 'G', 'T', 'P'];
        $i = min(count($units) - 1, max(0, (int)floor(log($size, 1024))));
        return round($size / (1024 ** $i), 2) . ' ' . $units[$i] . 'B';
    }

    public static function typeFa(string $type): string
    {
        return self::typeLabel($type, 'fa');
    }

    public static function typeLabel(string $type, string $lang = 'fa'): string
    {
        return MediaType::tryFrom($type)?->label($lang) ?? $type;
    }
}
