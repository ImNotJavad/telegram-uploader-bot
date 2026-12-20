<?php
declare(strict_types=1);

namespace Uploderbot\Shared;

/**
 * سازنده‌های کیبورد تلگرام
 */
final class Keyboard
{
    /** @param array<int, array<int, array<string, mixed>>> $rows */
    public static function inline(array $rows): string
    {
        return (string)json_encode(['inline_keyboard' => $rows, 'resize_keyboard' => true], JSON_UNESCAPED_UNICODE);
    }

    /** @param array<int, array<int, array<string, mixed>>> $rows */
    public static function reply(array $rows, bool $resize = true): string
    {
        return (string)json_encode(['keyboard' => $rows, 'resize_keyboard' => $resize], JSON_UNESCAPED_UNICODE);
    }

    /** @return array<int, array<string, string>> */
    public static function backRow(string $lang = 'fa'): array
    {
        return [['text' => Lang::t('btn_back', $lang)]];
    }

    public static function back(string $lang = 'fa'): string
    {
        return self::reply([self::backRow($lang)]);
    }

    /** @return array<int, array<string, string>> */
    public static function homeRow(): array
    {
        return [['text' => '🔙']];
    }
}
