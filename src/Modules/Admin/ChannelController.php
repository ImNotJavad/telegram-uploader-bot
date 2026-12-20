<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\Context;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\Validator;

/**
 * چنل رسانه، گروه لاگ، کانال ذخیره و لیست چنل‌ها (دوزبانه FA + EN)
 */
final class ChannelController
{
    public function __construct(
        private readonly Settings $settings,
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
    ) {}

    public function menu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->sendText(Lang::t('select_section_short', $lang), PanelView::mediaChannelMenu($lang), null, $ctx->chatId());
        $this->api->sendText(
            Lang::t('ch_extra_settings', $lang),
            Keyboard::inline([
                [['text' => Lang::t('ch_sched_btn', $lang), 'callback_data' => 'sched_ch_ask']],
                [
                    ['text' => Lang::t('ch_log_group_btn', $lang), 'callback_data' => 'set_log_group'],
                    ['text' => Lang::t('ch_storage_btn', $lang), 'callback_data' => 'set_storage_ch'],
                ],
            ]),
            null,
            $ctx->chatId()
        );
    }

    public function getMediaChannel(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ch = (string)$this->settings->get('media_channel', '');
        $msg = $ch !== '' ? Lang::t('ch_current', $lang, ['CH' => $ch]) : Lang::t('ch_none', $lang);
        $this->api->sendText($msg, null, null, $ctx->chatId());
    }

    public function setMediaChannelAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ch = (string)$this->settings->get('media_channel', '');
        $current = $ch !== '' ? $ch : Lang::t('not_set', $lang);
        $ctx->setStep('setch');
        $this->api->sendText(Lang::t('ch_set_ask', $lang, ['CH' => $current]), PanelView::back($lang), null, $ctx->chatId());
    }

    public function setMediaChannelSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = $ctx->text();
        if (preg_match('/^@[A-Za-z0-9_]+$/', $text) !== 1) {
            $this->api->sendText(Lang::t('ch_must_at', $lang), null, null, $ctx->chatId());
            return;
        }
        if (!$this->api->botIsAdminOf($text)) {
            $this->api->sendText(Lang::t('ch_not_admin', $lang, ['CH' => $text]), null, null, $ctx->chatId());
            return;
        }
        $this->settings->set(['media_channel' => $text]);
        $this->panel->notifySettingChanged('media_channel', $text);
        $this->panel->home($ctx);
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $this->api->sendText(Lang::t('ch_set_ok', $lang), $kb, null, $ctx->chatId());
    }

    public function deleteMediaChannelAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ctx->setStep('delch');
        $this->api->sendText(Lang::t('ch_del_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function deleteMediaChannelSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        if ($ctx->text() === (string)$this->settings->get('media_channel', '')) {
            $this->settings->set(['media_channel' => null]);
            $this->panel->notifySettingChanged('media_channel', null);
            $this->panel->home($ctx);
            $this->api->sendText(Lang::t('ch_del_ok', $lang), $kb, null, $ctx->chatId());
        } else {
            $this->api->sendText(Lang::t('ch_del_mismatch', $lang), null, null, $ctx->chatId());
        }
    }

    public function listAll(Context $ctx): void
    {
        $lang = $ctx->lang();
        $notSet = Lang::t('not_set', $lang);
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $med = $esc((string)$this->settings->get('media_channel', '') ?: $notSet);
        $locksRaw = (string)$this->settings->get('channels', '');
        $locks = $locksRaw !== '' ? str_replace('|', "\n", $esc($locksRaw)) : $notSet;
        $seen = $esc((string)$this->settings->get('seen_channel', '') ?: $notSet);
        $logGrp = $esc((string)$this->settings->get('log_group', '') ?: $notSet);
        $storage = $esc((string)$this->settings->get('storage_channel', '') ?: $notSet);
        $this->api->sendText(
            Lang::t('ch_list_all', $lang, [
                'MEDIA'   => $med,
                'LOG'     => $logGrp,
                'STORAGE' => $storage,
                'LOCKS'   => $locks,
                'SEEN'    => $seen,
            ]),
            null,
            null,
            $ctx->chatId()
        );
    }

    public function setLogGroupAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $cur = (string)$this->settings->get('log_group', '') ?: Lang::t('not_set', $lang);
        $ctx->setStep('set_log_group');
        $this->api->sendText(Lang::t('ch_log_group_ask', $lang, ['CUR' => $cur]), PanelView::back($lang), null, $ctx->chatId());
    }

    public function setLogGroupSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->saveTargetChannel($ctx, 'log_group', Lang::t('ch_log_group_label', $lang), $lang);
    }

    public function setStorageChAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $cur = (string)$this->settings->get('storage_channel', '') ?: Lang::t('not_set', $lang);
        $ctx->setStep('set_storage_ch');
        $this->api->sendText(Lang::t('ch_storage_ask', $lang, ['CUR' => $cur]), PanelView::back($lang), null, $ctx->chatId());
    }

    public function setStorageChSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->saveTargetChannel($ctx, 'storage_channel', Lang::t('ch_storage_label', $lang), $lang);
    }

    private function saveTargetChannel(Context $ctx, string $settingKey, string $label, string $lang): void
    {
        $raw = trim($ctx->text());
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        if ($raw === '/clear') {
            $this->settings->set([$settingKey => null]);
            $this->panel->notifySettingChanged($settingKey, null);
            $this->panel->home($ctx);
            $this->api->sendText(Lang::t('ch_target_cleared', $lang, ['LABEL' => $label]), $kb, null, $ctx->chatId());
            return;
        }
        $norm = Validator::normalizeChatTarget($raw);
        if ($norm === null) {
            $this->api->sendText(Lang::t('ch_target_bad_fmt', $lang), null, null, $ctx->chatId());
            return;
        }
        if (!$this->api->botIsAdminOf($norm)) {
            $this->api->sendText(Lang::t('ch_target_not_admin', $lang, ['CH' => $norm]), null, null, $ctx->chatId());
            return;
        }
        $this->settings->set([$settingKey => $norm]);
        $this->panel->notifySettingChanged($settingKey, $norm);
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('ch_target_saved', $lang, ['LABEL' => $label, 'CH' => $norm]), $kb, null, $ctx->chatId());
    }
}
