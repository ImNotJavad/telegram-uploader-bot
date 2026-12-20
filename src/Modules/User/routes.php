<?php
declare(strict_types=1);

/**
 * مسیرهای سمت کاربر عادی و جستجوی اینلاین (دوزبانه FA + EN)
 *
 * @var Uploderbot\Core\Router $router
 * @var array<string, mixed>   $adminOnly
 */

use Uploderbot\Modules\User\DiscoveryController;
use Uploderbot\Modules\User\DownloadController;
use Uploderbot\Modules\User\StartController;
use Uploderbot\Shared\Enums\Audience;

$router->inline([DiscoveryController::class, 'inlineSearch']);
$router->command('/start', [StartController::class, 'start']);
$router->command('/lang', [StartController::class, 'langMenu']);
$router->pattern('#^/(dl|get)_([A-Za-z0-9_-]+)$#', [DownloadController::class, 'dlCommand']);
$router->text('🔙', [StartController::class, 'back']);
$router->textKey('btn_back', [StartController::class, 'back'], ['audience' => Audience::User]);
$router->textKey('btn_exit_panel', [StartController::class, 'back'], $adminOnly);

$router->textKey('btn_top_downloads', [DiscoveryController::class, 'top']);
$router->textKey('btn_favorites', [DiscoveryController::class, 'favorites']);
$router->textKey('btn_history', [DiscoveryController::class, 'history']);
$router->textKey('btn_categories', [DiscoveryController::class, 'categories']);
$router->textKey('btn_language', [StartController::class, 'langMenu']);
$router->textKey('btn_contact', [StartController::class, 'contactAsk'], ['audience' => Audience::User]);
$router->textKey('btn_seen_confirm', [DownloadController::class, 'seenConfirm']);

$router->step('getfilepass', [DownloadController::class, 'passwordSubmit']);
$router->step('seenwait', [DownloadController::class, 'seenConfirmStep']);
$router->step('contact', [StartController::class, 'contactSend'], ['audience' => Audience::User]);

$router->callback('noop', [StartController::class, 'noop']);
$router->callback('join|', [DownloadController::class, 'join']);
$router->callback('like|', [DownloadController::class, 'like']);
$router->callback('dislike|', [DownloadController::class, 'dislike']);
$router->callback('fav|', [DiscoveryController::class, 'favToggle']);
$router->callback('tag|', [DiscoveryController::class, 'tagFilter']);
$router->callback('lang|', [StartController::class, 'langSet']);
