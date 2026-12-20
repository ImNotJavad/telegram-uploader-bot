<?php
declare(strict_types=1);

namespace Uploderbot\Modules\PublicUpload;

use Uploderbot\Core\Context;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\PanelService;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Modules\Media\MediaRepository;
use Uploderbot\Modules\User\UserRepository;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\Link;

/**
 * کنترلر صف تایید فایل‌های عمومی (Moderation)، سهمیه و کاربران VIP (دوزبانه FA + EN)
 */
final class ModerationController
{
    public function __construct(
        private readonly MediaRepository $media,
        private readonly UserRepository $users,
        private readonly Settings $settings,
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
    ) {}

    public function moderateApprove(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = substr($ctx->data(), 7);
        $bundle = $this->media->findBundle($code);
        if ($bundle === null) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('mod_bundle_not_found', $lang), true);
            return;
        }
        $this->media->updateByCode($code, ['status' => 'approved']);
        $this->api->answerCallback($ctx->callbackId(), Lang::t('mod_approved_toast', $lang));
        $this->api->editReplyMarkup($ctx->messageId(), Keyboard::inline([[['text' => Lang::t('mod_approved_btn', $lang), 'callback_data' => 'noop']]]), $ctx->chatId());
        $uid = (int)($bundle['uploader_id'] ?? 0);
        if ($uid > 0) {
            $userLang = $this->users->langOf($uid);
            $link = Link::download($this->api->botUsername(), $code);
            $this->api->withLang($userLang, fn () => $this->api->sendText(
                Lang::t('mod_approved_user', $userLang, ['CODE' => $code, 'LINK' => $link]),
                null,
                null,
                $uid
            ));
        }
    }

    public function moderateReject(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = substr($ctx->data(), 7);
        $bundle = $this->media->findBundle($code);
        if ($bundle === null) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('mod_bundle_not_found', $lang), true);
            return;
        }
        $uid = (int)($bundle['uploader_id'] ?? 0);
        $this->media->deleteByCode($code);
        $this->api->answerCallback($ctx->callbackId(), Lang::t('mod_rejected_toast', $lang));
        $this->api->editReplyMarkup($ctx->messageId(), Keyboard::inline([[['text' => Lang::t('mod_rejected_btn', $lang), 'callback_data' => 'noop']]]), $ctx->chatId());
        if ($uid > 0) {
            $userLang = $this->users->langOf($uid);
            $this->api->withLang($userLang, fn () => $this->api->sendText(
                Lang::t('mod_rejected_user', $userLang, ['CODE' => $code]),
                null,
                null,
                $uid
            ));
        }
    }

    public function settingsMenu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->sendText($this->settingsText($lang), $this->settingsKeyboard($lang), null, $ctx->chatId());
    }

    public function togglePublicUpload(Context $ctx): void
    {
        $lang = $ctx->lang();
        $next = $this->settings->flag('public_upload') ? 'off' : 'on';
        $this->settings->set(['public_upload' => $next]);
        $this->api->answerCallback($ctx->callbackId(), Lang::t($next === 'on' ? 'mod_pub_on_toast' : 'mod_pub_off_toast', $lang));
        $this->api->editText($ctx->messageId(), $this->settingsText($lang), $this->settingsKeyboard($lang), $ctx->chatId());
    }

    public function toggleModeration(Context $ctx): void
    {
        $lang = $ctx->lang();
        $next = $this->settings->flag('moderation_active') ? 'off' : 'on';
        $this->settings->set(['moderation_active' => $next]);
        $this->api->answerCallback($ctx->callbackId(), Lang::t($next === 'on' ? 'mod_queue_on_toast' : 'mod_queue_off_toast', $lang));
        $this->api->editText($ctx->messageId(), $this->settingsText($lang), $this->settingsKeyboard($lang), $ctx->chatId());
    }

    public function quotaAdjust(Context $ctx): void
    {
        $lang = $ctx->lang();
        $delta = str_ends_with($ctx->data(), 'add') ? 1 : -1;
        $next = max(1, min(500, $this->settings->int('daily_quota', 5) + $delta));
        $this->settings->set(['daily_quota' => $next]);
        $this->api->answerCallback($ctx->callbackId(), Lang::t('mod_quota_toast', $lang, ['Q' => $next]));
        $this->api->editText($ctx->messageId(), $this->settingsText($lang), $this->settingsKeyboard($lang), $ctx->chatId());
    }

    public function vipMenu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $now = time();
        $vips = $this->users->listActiveVips(20);
        $text = Lang::t('vip_header', $lang);
        if ($vips === []) {
            $text .= Lang::t('vip_empty', $lang);
        } else {
            foreach ($vips as $v) {
                $daysLeft = max(1, (int)ceil(((int)$v['vip_until'] - $now) / 86400));
                $text .= Lang::t('vip_item', $lang, ['UID' => $v['user_id'], 'DAYS' => $daysLeft]);
            }
        }
        $kb = Keyboard::inline([[['text' => Lang::t('vip_add_btn', $lang), 'callback_data' => 'vip_add_ask']]]);
        $this->api->sendText($text, $kb, null, $ctx->chatId());
    }

    public function vipAddAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('vip_set');
        $this->api->sendText(Lang::t('vip_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function vipAddSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $parts = preg_split('/\s+/', trim($ctx->text()));
        $uidStr = $parts[0] ?? '';
        $daysStr = $parts[1] ?? '';
        if (!ctype_digit($uidStr) || (int)$uidStr <= 0 || !ctype_digit($daysStr) || (int)$daysStr > 3650) {
            $this->api->sendText(Lang::t('vip_bad_fmt', $lang), null, null, $ctx->chatId());
            return;
        }
        $uid = (int)$uidStr;
        $days = (int)$daysStr;
        if (!$this->users->exists($uid)) {
            $this->api->sendText(Lang::t('err_user_not_started', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->users->setVipDays($uid, $days);
        $this->panel->home($ctx);
        $msg = $days > 0
            ? Lang::t('vip_saved', $lang, ['UID' => $uid, 'DAYS' => $days])
            : Lang::t('vip_revoked', $lang, ['UID' => $uid]);
        $this->api->sendText($msg, $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId());
    }

    private function settingsText(string $lang): string
    {
        return Lang::t('mod_settings_text', $lang, [
            'PUB' => Lang::t($this->settings->flag('public_upload') ? 'on_label' : 'off_label', $lang),
            'MOD' => Lang::t($this->settings->flag('moderation_active') ? 'on_label' : 'off_label', $lang),
            'Q'   => $this->settings->int('daily_quota', 5),
            'VQ'  => $this->settings->int('vip_quota', 50),
        ]);
    }

    private function settingsKeyboard(string $lang): string
    {
        $pubOn = $this->settings->flag('public_upload');
        $modOn = $this->settings->flag('moderation_active');
        $q = $this->settings->int('daily_quota', 5);
        return Keyboard::inline([
            [['text' => Lang::t($pubOn ? 'mod_pub_btn_on' : 'mod_pub_btn_off', $lang), 'callback_data' => 'pub_toggle']],
            [['text' => Lang::t($modOn ? 'mod_queue_btn_on' : 'mod_queue_btn_off', $lang), 'callback_data' => 'mod_toggle']],
            [
                ['text' => '➖', 'callback_data' => 'quota_dec'],
                ['text' => Lang::t('mod_quota_btn', $lang, ['Q' => $q]), 'callback_data' => 'noop'],
                ['text' => '➕', 'callback_data' => 'quota_add'],
            ],
        ]);
    }
}
