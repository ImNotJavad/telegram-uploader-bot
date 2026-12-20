<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\Context;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;

/**
 * کنترلر لینک‌های ردیابی UTM و قفل دعوت (دوزبانه FA + EN)
 */
final class UtmController
{
    public function __construct(
        private readonly TelegramAPI $api,
        private readonly Settings $settings,
        private readonly PanelService $panel,
        private readonly FeatureService $features,
    ) {}

    public function utmMenu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $links = $this->features->listUtm(15);
        $botUser = ltrim($this->api->botUsername(), '@');
        $text = Lang::t('utm_header', $lang);
        if ($links === []) {
            $text .= Lang::t('utm_empty', $lang);
        } else {
            foreach ($links as $l) {
                $src = htmlspecialchars((string)($l['slug'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $clicks = (int)($l['hits'] ?? $l['clicks'] ?? 0);
                $url = $botUser !== '' ? "https://t.me/{$botUser}?start=utm_{$src}" : "utm_{$src}";
                $text .= Lang::t('utm_item', $lang, ['SRC' => $src, 'CLICKS' => $clicks, 'URL' => $url]);
            }
        }
        $kb = Keyboard::inline([[['text' => Lang::t('utm_create_btn', $lang), 'callback_data' => 'utm_create']]]);
        $this->api->sendText($text, $kb, null, $ctx->chatId(), 'HTML');
    }

    public function utmCreateAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('utm_source');
        $this->api->sendText(Lang::t('utm_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function utmCreateSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $source = trim($ctx->text());
        if (!preg_match('/^[A-Za-z0-9_-]{2,32}$/', $source)) {
            $this->api->sendText(Lang::t('utm_invalid', $lang), null, null, $ctx->chatId());
            return;
        }
        if (!$this->features->createUtm($source, $source, $ctx->fromId())) {
            $this->api->sendText(Lang::t('utm_dup', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->features->logAdmin($ctx->fromId(), 'utm_create', $source);
        $botUser = ltrim($this->api->botUsername(), '@');
        $url = $botUser !== '' ? "https://t.me/{$botUser}?start=utm_{$source}" : "/start utm_{$source}";
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('utm_created', $lang, ['URL' => $url]), $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId(), 'HTML');
    }

    public function refLockMenu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $min = (int)$this->settings->get('ref_lock_min', 0);
        $status = $min > 0 ? Lang::t('ref_lock_active', $lang, ['MIN' => $min]) : Lang::t('ref_lock_inactive', $lang);
        $text = Lang::t('ref_lock_menu', $lang, ['STATUS' => $status]);
        $kb = Keyboard::inline([[['text' => Lang::t('ref_lock_set_btn', $lang), 'callback_data' => 'ref_lock_set']]]);
        $this->api->sendText($text, $kb, null, $ctx->chatId(), 'HTML');
    }

    public function refLockAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('ref_lock_min');
        $this->api->sendText(Lang::t('ref_lock_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function refLockSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $val = trim($ctx->text());
        if (!ctype_digit($val) || (int)$val > 10000) {
            $this->api->sendText(Lang::t('ref_lock_invalid', $lang), null, null, $ctx->chatId());
            return;
        }
        $min = (int)$val;
        $this->settings->set(['ref_lock_min' => $min]);
        $this->features->logAdmin($ctx->fromId(), 'ref_lock_set', (string)$min);
        $this->panel->home($ctx);
        $msg = $min > 0 ? Lang::t('ref_lock_saved', $lang, ['MIN' => $min]) : Lang::t('ref_lock_disabled', $lang);
        $this->api->sendText($msg, $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId());
    }
}
