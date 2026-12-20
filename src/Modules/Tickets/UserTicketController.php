<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Tickets;

use Uploderbot\Core\Auth;
use Uploderbot\Core\Cache;
use Uploderbot\Core\Context;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\FeatureService;
use Uploderbot\Modules\Admin\LogGroupService;
use Uploderbot\Modules\User\UserRepository;
use Uploderbot\Shared\Bidi;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\MediaDetect;
use Uploderbot\Shared\Validator;

/**
 * کنترلر تیکت‌های کاربر (ایجاد، گزارش محتوا، مشاهده تاریخچه، پاسخ و بستن تیکت — دوزبانه FA + EN)
 */
final class UserTicketController
{
    public function __construct(
        private readonly TicketRepository $tickets,
        private readonly Settings $settings,
        private readonly Cache $cache,
        private readonly Auth $auth,
        private readonly TelegramAPI $api,
        private readonly FeatureService $features,
        private readonly LogGroupService $logGroup,
        private readonly UserRepository $users,
    ) {}

    public function userMenu(Context $ctx): void
    {
        if (!$this->settings->flag('contact_active')) {
            return;
        }
        $lang = $ctx->lang();
        $kb = Keyboard::inline([
            [
                ['text' => Lang::t('tkt_btn_support', $lang), 'callback_data' => 'tkt_new|support'],
                ['text' => Lang::t('tkt_btn_bug', $lang), 'callback_data' => 'tkt_new|bug'],
            ],
            [
                ['text' => Lang::t('tkt_btn_my', $lang), 'callback_data' => 'tkt_my'],
            ],
        ]);
        $this->api->sendText(Lang::t('tkt_menu_text', $lang), $kb, null, $ctx->chatId());
    }

    public function startNew(Context $ctx): void
    {
        $lang = $ctx->lang();
        $parts = explode('|', $ctx->data(), 2);
        $cat = ($parts[0] ?? '') === 'report' ? TicketRepository::CAT_REPORT : ($parts[1] ?? TicketRepository::CAT_SUPPORT);
        $code = ($parts[0] ?? '') === 'report' ? trim((string)($parts[1] ?? '')) : '';

        if ($cat !== TicketRepository::CAT_REPORT && !$this->settings->flag('contact_active')) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('tkt_disabled', $lang), true);
            return;
        }

        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep("tkt_msg|{$cat}|{$code}");
        $prompt = $cat === TicketRepository::CAT_REPORT
            ? Lang::t('tkt_report_ask', $lang, ['CODE' => $code])
            : Lang::t('tkt_ask', $lang);
        $this->api->sendText($prompt, Keyboard::back($lang), null, $ctx->chatId());
    }

    public function submitNew(Context $ctx): void
    {
        $parts = explode('|', $ctx->step(), 3);
        $cat = $parts[1] ?? TicketRepository::CAT_SUPPORT;
        $code = $parts[2] ?? '';
        $lang = $ctx->lang();

        $rlKey = 'tkt_rl_' . $ctx->fromId();
        if (!$ctx->isAdmin && $this->cache->get($rlKey) !== null) {
            $this->api->sendText(Lang::t('tkt_rate_limit', $lang), null, null, $ctx->chatId());
            return;
        }

        $media = MediaDetect::detect($ctx->message());
        $text = trim($ctx->text() !== '' ? $ctx->text() : (string)($ctx->message()->caption ?? ''));
        if ($text === '' && $media === null) {
            $this->api->sendText(Lang::t('tkt_empty_msg', $lang), null, null, $ctx->chatId());
            return;
        }
        if (mb_strlen($text) > 2000) {
            $this->api->sendText(Lang::t('tkt_too_long', $lang), null, null, $ctx->chatId());
            return;
        }

        $ticketId = $this->tickets->create(
            $ctx->fromId(),
            $cat,
            $text,
            $code !== '' ? $code : null,
            $media['file_id'] ?? null,
            $media['type'] ?? null
        );
        $ctx->clearStep();
        if (!$ctx->isAdmin) {
            $this->cache->set($rlKey, '1', 30);
        }

        $userKb = Keyboard::inline([[
            ['text' => Lang::t('tkt_close_btn', $lang), 'callback_data' => "tkt_close|{$ticketId}"],
        ]]);
        $this->api->sendText(Lang::t('tkt_created', $lang, ['ID' => $ticketId]), $userKb, null, $ctx->chatId());

        $safeName = Validator::escapeHtml($ctx->firstName(), 40);
        $safeCode = Validator::escapeHtml($code);
        $fromId = $ctx->fromId();

        $this->notifyAdminsLocalizedWithMedia(
            static function (string $aLang) use ($ticketId, $cat, $safeCode, $code, $fromId, $safeName, $text): array {
                $catLabel = TicketRepository::categoryLabel($cat, $aLang);
                $safePreview = Validator::escapeHtml($text !== '' ? $text : Lang::t('tkt_media_placeholder', $aLang), 300);
                $targetLine = $code !== '' ? Lang::t('tkt_target_line', $aLang, ['CODE' => $safeCode]) : '';
                $html = Lang::t('tkt_admin_new', $aLang, [
                    'ID'      => $ticketId,
                    'CAT'     => $catLabel,
                    'TARGET'  => $targetLine,
                    'UID'     => $fromId,
                    'NAME'    => $safeName,
                    'PREVIEW' => $safePreview,
                ]);
                $kb = Keyboard::inline([
                    [
                        ['text' => Lang::t('tkt_reply_admin_btn', $aLang, ['ID' => $ticketId]), 'callback_data' => "tkt_reply|{$ticketId}"],
                        ['text' => Lang::t('tkt_history_btn', $aLang), 'callback_data' => "tkt_view|{$ticketId}"],
                    ],
                    [
                        ['text' => Lang::t('tkt_close_btn', $aLang), 'callback_data' => "tkt_close|{$ticketId}"],
                    ],
                ]);
                return ['text' => $html, 'keyboard' => $kb];
            },
            $media !== null ? $fromId : null,
            $media !== null ? $ctx->messageId() : null
        );
        $this->logGroup->logTicket(
            $ticketId,
            $fromId,
            TicketRepository::categoryLabel($cat, $lang),
            $text !== '' ? $text : Lang::t('tkt_media_placeholder', $lang),
            $lang
        );
    }

    public function myTickets(Context $ctx): void
    {
        $this->api->answerCallback($ctx->callbackId());
        $lang = $ctx->lang();
        $list = $this->tickets->listByUser($ctx->fromId(), 10);
        if ($list === []) {
            $this->api->sendText(Lang::t('tkt_my_empty', $lang), null, null, $ctx->chatId());
            return;
        }
        $rows = [];
        foreach ($list as $t) {
            $tid = (int)$t['id'];
            $st = TicketRepository::statusLabel((string)$t['status'], $lang);
            $cat = TicketRepository::categoryLabel((string)$t['category'], $lang);
            $rows[] = [['text' => "#{$tid} | {$cat} | {$st}", 'callback_data' => "tkt_view|{$tid}"]];
        }
        $this->api->sendText(Lang::t('tkt_my_header', $lang), Keyboard::inline($rows), null, $ctx->chatId());
    }

    public function viewTicket(Context $ctx): void
    {
        $lang = $ctx->lang();
        $tid = (int)substr($ctx->data(), 9);
        $ticket = $this->tickets->find($tid);
        if ($ticket === null || (!$ctx->isAdmin && (int)$ticket['user_id'] !== $ctx->fromId())) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('tkt_not_found', $lang), true);
            return;
        }
        $this->api->answerCallback($ctx->callbackId());
        $msgs = $this->tickets->messages($tid, 12);
        $cat = TicketRepository::categoryLabel((string)$ticket['category'], $lang);
        $st = TicketRepository::statusLabel((string)$ticket['status'], $lang);
        $out = Lang::t('tkt_view_header', $lang, [
            'ID'     => $tid,
            'CAT'    => $cat,
            'STATUS' => $st,
            'UID'    => (int)$ticket['user_id'],
        ]);
        if (!empty($ticket['target_code'])) {
            $out .= Lang::t('tkt_view_target', $lang, ['CODE' => Validator::escapeHtml((string)$ticket['target_code'])]);
        }
        $out .= "\n";
        $mediaPh = Lang::t('tkt_media_placeholder', $lang);
        foreach ($msgs as $m) {
            $who = Lang::t($m['sender_role'] === 'admin' ? 'tkt_role_admin' : 'tkt_role_user', $lang);
            $body = $m['message_text'] ? Validator::escapeHtml((string)$m['message_text'], 250) : $mediaPh;
            $out .= "{$who}: {$body}\n";
        }

        $rows = [];
        if ($ticket['status'] !== TicketRepository::STATUS_CLOSED) {
            $rows[] = [
                $ctx->isAdmin
                    ? ['text' => Lang::t('tkt_reply_admin_btn', $lang, ['ID' => $tid]), 'callback_data' => "tkt_reply|{$tid}"]
                    : ['text' => Lang::t('tkt_reply_user_btn', $lang), 'callback_data' => "tkt_ureply|{$tid}"],
                ['text' => Lang::t('tkt_close_btn', $lang), 'callback_data' => "tkt_close|{$tid}"],
            ];
        }
        $this->api->sendText($out, $rows !== [] ? Keyboard::inline($rows) : null, null, $ctx->chatId());
    }

    public function userReplyAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $tid = (int)substr($ctx->data(), 11);
        $ticket = $this->tickets->find($tid);
        if ($ticket === null || (int)$ticket['user_id'] !== $ctx->fromId() || $ticket['status'] === TicketRepository::STATUS_CLOSED) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('tkt_open_not_found', $lang), true);
            return;
        }
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep("tkt_ureply|{$tid}");
        $this->api->sendText(Lang::t('tkt_ureply_ask', $lang, ['ID' => $tid]), Keyboard::back($lang), null, $ctx->chatId());
    }

    public function userReplySend(Context $ctx): void
    {
        $lang = $ctx->lang();
        $tid = (int)(explode('|', $ctx->step())[1] ?? 0);
        $ticket = $this->tickets->find($tid);
        if ($ticket === null || (int)$ticket['user_id'] !== $ctx->fromId()) {
            $ctx->clearStep();
            return;
        }
        if ($ticket['status'] === TicketRepository::STATUS_CLOSED) {
            $ctx->clearStep();
            $this->api->sendText(Lang::t('tkt_closed_no_reply', $lang), null, null, $ctx->chatId());
            return;
        }
        $media = MediaDetect::detect($ctx->message());
        $text = trim($ctx->text() !== '' ? $ctx->text() : (string)($ctx->message()->caption ?? ''));
        if ($text === '' && $media === null) {
            $this->api->sendText(Lang::t('tkt_send_msg_or_media', $lang), null, null, $ctx->chatId());
            return;
        }
        if (mb_strlen($text) > 2000) {
            $this->api->sendText(Lang::t('tkt_too_long', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->tickets->addMessage($tid, $ctx->fromId(), 'user', $text, $media['file_id'] ?? null, $media['type'] ?? null);
        $ctx->clearStep();
        $this->api->sendText(Lang::t('tkt_ureply_sent', $lang, ['ID' => $tid]), null, null, $ctx->chatId());

        $fromId = $ctx->fromId();
        $this->notifyAdminsLocalizedWithMedia(
            static function (string $aLang) use ($tid, $fromId, $text): array {
                $safe = Validator::escapeHtml($text !== '' ? $text : Lang::t('tkt_media_placeholder', $aLang), 300);
                $kb = Keyboard::inline([[
                    ['text' => Lang::t('tkt_reply_admin_btn', $aLang, ['ID' => $tid]), 'callback_data' => "tkt_reply|{$tid}"],
                    ['text' => Lang::t('tkt_close_short_btn', $aLang), 'callback_data' => "tkt_close|{$tid}"],
                ]]);
                return [
                    'text'     => Lang::t('tkt_ureply_admin_msg', $aLang, ['ID' => $tid, 'UID' => $fromId, 'BODY' => $safe]),
                    'keyboard' => $kb,
                ];
            },
            $media !== null ? $fromId : null,
            $media !== null ? $ctx->messageId() : null
        );
    }

    /** @param callable(string): array{text: string, keyboard: ?string} $builder */
    private function notifyAdminsLocalizedWithMedia(callable $builder, ?int $fromChatId, ?int $forwardMessageId): void
    {
        $adminIds = $this->auth->configAdminIds();
        if ($adminIds === []) {
            return;
        }
        if (count($adminIds) === 1) {
            $adminId = $adminIds[0];
            $aLang = $this->users->langOf($adminId);
            $built = $builder($aLang);
            if ($fromChatId !== null && $forwardMessageId !== null) {
                $this->api->forwardMessage($adminId, $fromChatId, $forwardMessageId);
            }
            $this->api->withLang($aLang, fn () => $this->api->sendText($built['text'], $built['keyboard'], null, $adminId));
            return;
        }
        $concurrency = min(10, count($adminIds));
        if ($fromChatId !== null && $forwardMessageId !== null) {
            $fwdRequests = [];
            foreach ($adminIds as $adminId) {
                $fwdRequests[] = [
                    'method' => 'forwardMessage',
                    'params' => [
                        'chat_id'      => $adminId,
                        'from_chat_id' => $fromChatId,
                        'message_id'   => $forwardMessageId,
                    ],
                ];
            }
            $this->api->callBatch($fwdRequests, $concurrency);
        }
        $msgRequests = [];
        foreach ($adminIds as $adminId) {
            $aLang = $this->users->langOf($adminId);
            $built = $builder($aLang);
            $msgRequests[] = [
                'method' => 'sendMessage',
                'params' => [
                    'chat_id'                  => $adminId,
                    'text'                     => Bidi::formatHtml($built['text'], $aLang),
                    'reply_markup'             => $built['keyboard'],
                    'parse_mode'               => 'HTML',
                    'disable_web_page_preview' => true,
                ],
            ];
        }
        $this->api->callBatch($msgRequests, $concurrency);
    }

    public function closeTicket(Context $ctx): void
    {
        $lang = $ctx->lang();
        $tid = (int)substr($ctx->data(), 10);
        $ticket = $this->tickets->find($tid);
        if ($ticket === null || (!$ctx->isAdmin && (int)$ticket['user_id'] !== $ctx->fromId())) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('tkt_not_found', $lang), true);
            return;
        }
        $this->tickets->close($tid);
        $this->api->answerCallback($ctx->callbackId(), Lang::t('tkt_closed_toast', $lang));
        $this->api->editText($ctx->messageId(), Lang::t('tkt_closed_msg', $lang, ['ID' => $tid]), null, $ctx->chatId());
    }
}
