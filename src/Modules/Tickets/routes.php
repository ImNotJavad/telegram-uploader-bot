<?php
declare(strict_types=1);

/**
 * مسیرهای تیکت پشتیبانی، گزارش باگ/محتوا و ارتباط مستقیم با کاربر (دوزبانه FA + EN)
 *
 * @var Uploderbot\Core\Router $router
 * @var array<string, mixed>   $adminOnly
 */

use Uploderbot\Modules\Tickets\AdminTicketController;
use Uploderbot\Modules\Tickets\ContactController;
use Uploderbot\Modules\Tickets\UserTicketController;
use Uploderbot\Shared\Enums\Audience;

$router->textKey('btn_support_menu', [UserTicketController::class, 'userMenu'], ['audience' => Audience::User]);
$router->callback('tkt_new|', [UserTicketController::class, 'startNew']);
$router->callback('report|', [UserTicketController::class, 'startNew']);
$router->step('tkt_msg|', [UserTicketController::class, 'submitNew']);
$router->callback('tkt_my', [UserTicketController::class, 'myTickets']);
$router->callback('tkt_view|', [UserTicketController::class, 'viewTicket']);
$router->callback('tkt_ureply|', [UserTicketController::class, 'userReplyAsk']);
$router->step('tkt_ureply|', [UserTicketController::class, 'userReplySend']);
$router->callback('tkt_close|', [UserTicketController::class, 'closeTicket']);

$router->textKey('btn_tickets', [AdminTicketController::class, 'adminList'], $adminOnly);
$router->callback('tkt_reply|', [AdminTicketController::class, 'adminReplyAsk'], $adminOnly);
$router->step('tkt_areply|', [AdminTicketController::class, 'adminReplySend'], $adminOnly);

$router->textKey('btn_contact', [ContactController::class, 'menu'], $adminOnly);
$router->callback('pmuser', [ContactController::class, 'pmAsk'], $adminOnly);
$router->callback('reply|', [ContactController::class, 'replyAsk'], $adminOnly);
$router->step('pmid', [ContactController::class, 'pmUserId'], $adminOnly);
$router->step('pmtext', [ContactController::class, 'pmSend'], $adminOnly);
