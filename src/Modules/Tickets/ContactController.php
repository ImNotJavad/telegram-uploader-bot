<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Tickets;

use Uploderbot\Core\Context;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\PanelService;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Modules\User\UserRepository;
use Uploderbot\Shared\Lang;

/**
 * مدیریت ارتباط با پشتیبانی، ارسال پیام و پاسخ تک‌کلیکی به تیکت کاربر (دوزبانه FA + EN)
 */
final class ContactController
{
    public function __construct(
        private readonly Settings $settings,
        private readonly UserRepository $users,
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
    ) {}

    public function menu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->sendText(
            PanelView::schemaMenuText('contact', $lang),
            PanelView::contact($this->settings->flag('contact_active'), $lang),
            null,
            $ctx->chatId()
        );
    }

    public function pmAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $this->api->deleteMessage($ctx->messageId(), $ctx->chatId());
        $ctx->setStep('pmid');
        $this->api->sendText(Lang::t('contact_pm_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    /** دکمه شیشه‌ای «↩️ پاسخ به کاربر» زیر پیام تیکت */
    public function replyAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $targetStr = substr($ctx->data(), 6);
        if (!ctype_digit($targetStr) || (int)$targetStr <= 0) {
            $this->api->answerCallback($ctx->callbackId());
            return;
        }
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('pmtext', $targetStr);
        $this->api->sendText(Lang::t('contact_pm_text_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function pmUserId(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = $ctx->text();
        if (!ctype_digit($text) || (int)$text <= 0) {
            $this->api->sendText(Lang::t('contact_pm_invalid_id', $lang), null, null, $ctx->chatId());
            return;
        }
        if (!$this->users->exists((int)$text)) {
            $this->api->sendText(Lang::t('contact_pm_no_user', $lang), null, null, $ctx->chatId());
            return;
        }
        $ctx->setStep('pmtext', $text);
        $this->api->sendText(Lang::t('contact_pm_text_ask', $lang), null, null, $ctx->chatId());
    }

    public function pmSend(Context $ctx): void
    {
        $lang = $ctx->lang();
        $target = (int)$ctx->save();
        if ($target <= 0) {
            $this->panel->home($ctx);
            return;
        }
        $res = $this->api->copyMessage($target, $ctx->fromId(), $ctx->messageId());
        $this->panel->home($ctx);
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $msg = ($res && !empty($res->ok))
            ? PanelView::contactPmSent($target, $lang)
            : Lang::t('contact_pm_failed', $lang);
        $this->api->sendText($msg, $kb, null, $ctx->chatId());
    }
}
