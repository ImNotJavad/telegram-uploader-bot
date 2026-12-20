<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\Context;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Shared\Lang;

/**
 * تنظیمات تبلیغ بعد/قبل از دانلود (پشتیبانی از متن یا هر پیام رسانه‌ای — دوزبانه FA + EN)
 */
final class AdsController
{
    public function __construct(
        private readonly Settings $settings,
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
    ) {}

    public function menu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $pos = (string)$this->settings->get('ad_position', 'after');
        $text = PanelView::adsStateText(
            $this->settings->flag('ad_active'),
            (string)$this->settings->get('ad_text', ''),
            $this->settings->int('ad_msg_id', 0) > 0,
            $pos,
            $lang
        );
        $this->api->sendText($text, PanelView::adsMenu($lang), null, $ctx->chatId());
        $this->api->sendText(PanelView::schemaMenuText('ads', $lang), PanelView::adsPositionInline($pos, $lang), null, $ctx->chatId());
    }

    public function activate(Context $ctx): void
    {
        $lang = $ctx->lang();
        $hasText = (string)$this->settings->get('ad_text', '') !== '';
        $hasMedia = $this->settings->int('ad_msg_id', 0) > 0;
        if (!$hasText && !$hasMedia) {
            $this->api->sendText(Lang::t('ads_need_banner', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->settings->set(['ad_active' => 'on']);
        $this->panel->notifySettingChanged('ad_active', 'on');
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $this->api->sendText(Lang::t('ads_enabled', $lang), $kb, null, $ctx->chatId());
    }

    public function deactivate(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->settings->set(['ad_active' => 'off']);
        $this->panel->notifySettingChanged('ad_active', 'off');
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $this->api->sendText(Lang::t('ads_disabled', $lang), $kb, null, $ctx->chatId());
    }

    public function deleteBanner(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->settings->set([
            'ad_text'     => null,
            'ad_msg_chat' => null,
            'ad_msg_id'   => null,
            'ad_active'   => 'off',
        ]);
        $this->panel->notifySettingChanged('ad_text', null);
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $this->api->sendText(Lang::t('ads_deleted', $lang), $kb, null, $ctx->chatId());
    }

    public function bannerAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ctx->setStep('setbanner');
        $this->api->sendText(Lang::t('ads_banner_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function bannerSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        if ($ctx->text() !== '') {
            $this->settings->set([
                'ad_text'     => $ctx->text(),
                'ad_msg_chat' => null,
                'ad_msg_id'   => null,
            ]);
            $this->panel->notifySettingChanged('ad_text', $ctx->text());
        } elseif ($ctx->message() !== null && $ctx->messageId() > 0) {
            $this->settings->set([
                'ad_text'     => null,
                'ad_msg_chat' => $ctx->fromId(),
                'ad_msg_id'   => $ctx->messageId(),
            ]);
            $this->panel->notifySettingChanged('ad_msg_id', $ctx->messageId());
        } else {
            return;
        }
        $this->panel->home($ctx);
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $this->api->sendText(Lang::t('ads_banner_saved', $lang), $kb, null, $ctx->chatId());
    }
}
