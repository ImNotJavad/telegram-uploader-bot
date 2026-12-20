<?php
declare(strict_types=1);

/**
 * مسیرهای ارسال همگانی و گروهی (دوزبانه FA + EN)
 *
 * @var Uploderbot\Core\Router $router
 * @var array<string, mixed>   $ownerOnly
 */

use Uploderbot\Modules\Broadcast\BroadcastController;

$router->textKey('btn_bc_copy', [BroadcastController::class, 'copyAsk'], $ownerOnly);
$router->textKey('btn_bc_forward', [BroadcastController::class, 'forwardAsk'], $ownerOnly);
$router->callback('bc_target|', [BroadcastController::class, 'setTarget'], $ownerOnly);
$router->step('sendall_', [BroadcastController::class, 'sourceReceived'], $ownerOnly);
$router->textKey('btn_bc_cancel', [BroadcastController::class, 'cancel'], $ownerOnly);
