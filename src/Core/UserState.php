<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * مدیریت ساخت‌یافته داده‌های مرحله کاربر (users.save)
 *
 * مقادیر جدید به‌صورت JSON ذخیره می‌شوند و در خواندن با فرمت قدیمی (جداساز |)
 * نیز کاملاً سازگار است تا جلسات درحال‌اجرا هنگام ارتقا نشکنند.
 */
final class UserState
{
    /** @param array<string, mixed> $data */
    public static function encode(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    public static function decode(string $raw): array
    {
        if ($raw === '' || !str_starts_with($raw, '{')) {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * خواندن جفت CODE|until برای قفل سین با پشتیبانی از JSON و فرمت قدیمی
     * @return array{code: string, until: int}
     */
    public static function parseSeenWait(string $raw): array
    {
        $json = self::decode($raw);
        if (isset($json['code'])) {
            return [
                'code'  => (string)$json['code'],
                'until' => (int)($json['until'] ?? 0),
            ];
        }
        $parts = explode('|', $raw, 2);
        return [
            'code'  => (string)($parts[0] ?? ''),
            'until' => (int)($parts[1] ?? 0),
        ];
    }

    /**
     * خواندن داده مرحله آپلود تکی (JSON جدید یا size|type|file_id قدیمی)
     * @return array{size: int, type: string, file_id: string, file_unique_id?: string, orig_caption?: string}
     */
    public static function parseSingleUpload(string $raw): array
    {
        $json = self::decode($raw);
        if (isset($json['file_id'])) {
            return [
                'size'           => (int)($json['size'] ?? 0),
                'type'           => (string)($json['type'] ?? 'document'),
                'file_id'        => (string)$json['file_id'],
                'file_unique_id' => (string)($json['file_unique_id'] ?? ''),
                'orig_caption'   => (string)($json['orig_caption'] ?? ''),
            ];
        }
        $parts = explode('|', $raw, 3);
        return [
            'size'           => (int)($parts[0] ?? 0),
            'type'           => (string)($parts[1] ?? 'document'),
            'file_id'        => (string)($parts[2] ?? ''),
            'file_unique_id' => '',
        ];
    }

    /**
     * خواندن داده مرحله آپلود گروهی (JSON جدید یا code|caption قدیمی)
     * @return array{code: string, caption: ?string}
     */
    public static function parseGroupUpload(string $raw): array
    {
        $json = self::decode($raw);
        if (array_key_exists('code', $json) || array_key_exists('caption', $json)) {
            $cap = $json['caption'] ?? null;
            return [
                'code'    => (string)($json['code'] ?? ''),
                'caption' => is_string($cap) && $cap !== '' ? $cap : null,
            ];
        }
        $parts = explode('|', $raw, 2);
        $cap = (string)($parts[1] ?? '');
        return [
            'code'    => (string)($parts[0] ?? ''),
            'caption' => $cap !== '' ? $cap : null,
        ];
    }
}
