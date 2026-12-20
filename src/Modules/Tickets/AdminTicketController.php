<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Tickets;

use Uploderbot\Core\Context;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\PanelService;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Modules\User\UserRepository;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\MediaDetect;
use Uploderbot\Shared\Validator;

/**
 * کنترلر صف ادمین تیکت‌ها و ارسال پاسخ مدیریت (دوزبانه FA + EN)
 */
final class AdminTicketController
{
    public function __construct(
        private readonly TicketRepository $tickets,
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
        private readonly UserRepository $users,
    ) {}

    public function adminList(Context $ctx): void
    {
        $lang = $ctx->lang();
        $list = $this->tickets->listOpen(15);
        if ($list === []) {
            $this->api->sendText(Lang::t('tkt_admin_empty', $lang), null, null, $ctx->chatId());
            return;
        }
        $rows = [];
        foreach ($list as $t) {
            $tid = (int)$t['id'];
            $cat = TicketRepository::categoryLabel((string)$t['category'], $lang);
            $st = TicketRepository::statusLabel((string)$t['status'], $lang);
            $rows[] = [['text' => "#{$tid} | {$cat} | {$st}", 'callback_data' => "tkt_view|{$tid}"]];
        }
        $this->api->sendText(Lang::t('tkt_admin_header', $lang), Keyboard::inline($rows), null, $ctx->chatId());
    }

    public function adminReplyAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $tid = (int)substr($ctx->data(), 10);
        if ($this->tickets->find($tid) === null) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('tkt_not_found', $lang), true);
            return;
        }
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep("tkt_areply|{$tid}");
        $this->api->sendText(Lang::t('tkt_areply_ask', $lang, ['ID' => $tid]), PanelView::back($lang), null, $ctx->chatId());
    }

    public function adminReplySend(Context $ctx): void
    {
        $lang = $ctx->lang();
        $tid = (int)(explode('|', $ctx->step())[1] ?? 0);
        $ticket = $this->tickets->find($tid);
        if ($ticket === null) {
            $this->panel->home($ctx);
            return;
        }
        $media = MediaDetect::detect($ctx->message());
        $text = trim($ctx->text() !== '' ? $ctx->text() : (string)($ctx->message()->caption ?? ''));
        if ($text === '' && $media === null) {
            $this->api->sendText(Lang::t('tkt_send_msg_or_media', $lang), null, null, $ctx->chatId());
            return;
        }

        $this->tickets->addMessage($tid, $ctx->fromId(), 'admin', $text, $media['file_id'] ?? null, $media['type'] ?? null);
        $targetUid = (int)$ticket['user_id'];
        $userLang = $this->users->langOf($targetUid);
        $userKb = Keyboard::inline([[
            ['text' => Lang::t('tkt_reply_user_btn', $userLang), 'callback_data' => "tkt_ureply|{$tid}"],
            ['text' => Lang::t('tkt_close_btn', $userLang), 'callback_data' => "tkt_close|{$tid}"],
        ]]);
        $res = $this->api->withLang($userLang, function () use ($media, $targetUid, $tid, $text, $userKb, $userLang): ?object {
            if ($media !== null) {
                return $this->api->sendMedia($media['type'], $targetUid, $media['file_id'], [
                    'caption'      => Lang::t('tkt_support_reply_hdr', $userLang, ['ID' => $tid, 'BODY' => Validator::escapeHtml($text, 900)]),
                    'parse_mode'   => 'HTML',
                    'reply_markup' => $userKb,
                ]);
            }
            return $this->api->sendText(
                Lang::t('tkt_support_reply_hdr', $userLang, ['ID' => $tid, 'BODY' => Validator::escapeHtml($text, 3900)]),
                $userKb,
                null,
                $targetUid
            );
        });

        $this->panel->home($ctx);
        $statusMsg = ($res && !empty($res->ok))
            ? Lang::t('tkt_areply_sent', $lang, ['ID' => $tid, 'UID' => $targetUid])
            : Lang::t('tkt_areply_failed', $lang);
        $this->api->sendText($statusMsg, $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId());
    }
}
