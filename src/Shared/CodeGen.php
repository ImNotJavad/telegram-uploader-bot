<?php
declare(strict_types=1);

namespace Uploderbot\Shared;

use Uploderbot\Core\Database;

/**
 * تولید کد تصادفی بسته رسانه با بررسی عدم تکرار در جدول bundles
 */
final class CodeGen
{
    public const string CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function random(Database $db, int $length = 6): string
    {
        $maxIdx = strlen(self::CHARS) - 1;
        for ($attempt = 0; $attempt < 64; $attempt++) {
            $code = '';
            for ($i = 0; $i < $length; $i++) {
                $code .= self::CHARS[random_int(0, $maxIdx)];
            }
            $exists = $db->fetchOne(
                'SELECT 1 FROM bundles WHERE code = :c1 OR slug = :c2 LIMIT 1',
                [':c1' => $code, ':c2' => $code]
            );
            if ($exists === null) {
                return $code;
            }
        }
        return strtoupper(bin2hex(random_bytes(max(4, (int)ceil($length / 2)))));
    }
}
