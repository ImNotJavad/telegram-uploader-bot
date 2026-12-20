<?php
declare(strict_types=1);

/**
 * مسیرهای قفل عضویت اجباری (دائمی/زمانی/هدف ممبر) و قفل سین پست (دوزبانه FA + EN)
 *
 * @var Uploderbot\Core\Router  $router
 * @var callable(string): array $permRoute
 */

use Uploderbot\Modules\Locks\LocksController;

$locksPerm = $permRoute('locks');

$router->textKey('btn_lock_channel', [LocksController::class, 'menu'], $locksPerm);
$router->callback('backch', [LocksController::class, 'menuCb'], $locksPerm);
$router->callback('listch', [LocksController::class, 'listChannels'], $locksPerm);
$router->callback('addchbefor', [LocksController::class, 'addChoice'], $locksPerm);
$router->callback('templock', [LocksController::class, 'tempMenu'], $locksPerm);
$router->callback('addchlock', [LocksController::class, 'addPublic'], $locksPerm);
$router->callback('privetchannel', [LocksController::class, 'addPrivate'], $locksPerm);
$router->step('addchlock', [LocksController::class, 'savePublic'], $locksPerm);
$router->step('privetchannel', [LocksController::class, 'savePrivate'], $locksPerm);
$router->callback('addtimedlock', [LocksController::class, 'addTimedAsk'], $locksPerm);
$router->step('timedch', [LocksController::class, 'saveTimedChannel'], $locksPerm);
$router->step('timedhrs', [LocksController::class, 'saveTimedHours'], $locksPerm);
$router->callback('addmemberlock', [LocksController::class, 'addMemberAsk'], $locksPerm);
$router->step('memberch', [LocksController::class, 'saveMemberChannel'], $locksPerm);
$router->step('membercnt', [LocksController::class, 'saveMemberCount'], $locksPerm);
$router->callback('delchlock', [LocksController::class, 'deleteList'], $locksPerm);
$router->callback('delchannel|', [LocksController::class, 'deleteConfirm'], $locksPerm);
$router->callback('yesdelchannel|', [LocksController::class, 'deleteYes'], $locksPerm);

$router->textKey('btn_lock_seen', [LocksController::class, 'seenMenu'], $locksPerm);
$router->callback('seenchset', [LocksController::class, 'seenChannelAsk'], $locksPerm);
$router->step('seench', [LocksController::class, 'seenChannelSave'], $locksPerm);
