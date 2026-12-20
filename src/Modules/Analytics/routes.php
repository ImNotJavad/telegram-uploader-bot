<?php
declare(strict_types=1);

/**
 * مسیرهای آمار بازه‌ای، لیست کاربران، خروجی و سلامت سیستم (دوزبانه FA + EN)
 *
 * @var Uploderbot\Core\Router   $router
 * @var array<string, mixed>     $ownerOnly
 * @var array<string, mixed>     $ownerGate
 * @var callable(string): array  $permRoute
 */

use Uploderbot\Modules\Analytics\StatsController;

$router->textKey('btn_stats', [StatsController::class, 'stats'], $permRoute('stats'));
$router->callback('stats_win|', [StatsController::class, 'statsWindow'], $permRoute('stats'));
$router->callback('stats_custom', [StatsController::class, 'statsCustomAsk'], $permRoute('stats'));
$router->step('stats_custom_win', [StatsController::class, 'statsCustomShow'], $permRoute('stats'));
$router->callback('ulist|', [StatsController::class, 'userList'], $permRoute('stats'));
$router->callback('uexport|', [StatsController::class, 'userExport'], $permRoute('stats'));
$router->callback('bc_seg|', [StatsController::class, 'segmentBroadcastAsk'], $ownerGate);
$router->step('bc_seg_msg', [StatsController::class, 'segmentBroadcastSend'], $ownerGate);

$router->command('/health', [StatsController::class, 'health'], $ownerOnly);
$router->command('/backup', [StatsController::class, 'backup'], $ownerOnly);
