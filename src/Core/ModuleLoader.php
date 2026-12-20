<?php
declare(strict_types=1);

namespace Uploderbot\Core;

use Uploderbot\Shared\Enums\Audience;

/**
 * کشف و بارگذاری خودکار مسیرهای ماژول‌های src/Modules/*\/routes.php
 */
final class ModuleLoader
{
    private const string OWNER_ONLY_DENY = '❌ این بخش فقط مخصوص ادمین‌های اصلی است.';

    public static function register(App $app, Router $router, string $modulesDir): void
    {
        if (!is_dir($modulesDir)) {
            return;
        }

        $adminOnly = ['audience' => Audience::Admin];
        $ownerOnly = ['audience' => Audience::Admin, 'ownerOnly' => true];
        $ownerGate = ['audience' => Audience::Admin, 'ownerOnly' => true, 'denyMessage' => self::OWNER_ONLY_DENY];
        $permRoute = static fn (string $perm): array => ['audience' => Audience::Admin, 'perm' => $perm];

        $files = glob($modulesDir . '/*/routes.php') ?: [];
        sort($files);

        $registerModule = static function (string $file) use ($app, $router, $adminOnly, $ownerOnly, $ownerGate, $permRoute): void {
            require $file;
        };

        foreach ($files as $file) {
            $registerModule($file);
        }
    }
}
