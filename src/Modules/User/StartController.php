<?php
declare(strict_types=1);

namespace Uploderbot\Modules\User;

use Uploderbot\Core\Auth;
use Uploderbot\Core\Config;
use Uploderbot\Core\Context;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\FeatureService;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Modules\Locks\LockService;
use Uploderbot\Shared\Bidi;
use Uploderbot\Shared\Channel;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;

/**
 * کنترلر شروع ربات، بازگشت، انتخاب زبان و ارتباط اولیه کاربر
 */
final class StartController
{
    public function __construct(
        private readonly DeliveryService $delivery,
        private readonly LockService $locks,
        private readonly Settings $settings,
        private readonly Config $config,
        private readonly Auth $auth,
        private readonly TelegramAPI $api,
        private readonly FeatureService $features,
        private readonly UserRepository $users,
    ) {}

    public function start(Context $ctx): void
    {
        $payload = trim(substr($ctx->text(), 6));
        $bot = preg_quote($this->api->botUsername(), '#');
        $payload = preg_replace('#^@' . $bot . '\s*#i', '', $payload) ?? '';

        if (str_starts_with($payload, 'ref_')) {
            $this->features->recordReferral((int)substr($payload, 4), $ctx->fromId());
            $payload = '';
        } elseif (str_starts_with($payload, 'utm_')) {
            $this->features->trackUtm(substr($payload, 4));
            $payload = '';
        }

        $payload = preg_replace('#^(dl|get)_#', '', $payload) ?? '';

        $ctx->clearStep();
        if ($payload !== '') {
            $this->delivery->deliver($ctx, $payload);
            return;
        }
        $this->sendHome($ctx);
    }

    public function back(Context $ctx): void
    {
        $ctx->clearStep();
        $this->sendHome($ctx);
    }

    public function noop(Context $ctx): void
    {
        $this->api->answerCallback($ctx->callbackId());
    }

    public function contactAsk(Context $ctx): void
    {
        if (!$this->settings->flag('contact_active')) {
            return;
        }
        $lang = $ctx->lang();
        $ctx->setStep('contact');
        $this->api->sendText(Lang::t('contact_ask', $lang), Keyboard::back($lang), null, $ctx->chatId());
    }

    public function contactSend(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ctx->clearStep();
        $this->api->sendText(Lang::t('contact_sent', $lang), null, null, $ctx->chatId());
        $adminIds = $this->auth->configAdminIds();
        if (count($adminIds) === 1) {
            $adminId = $adminIds[0];
            $adminLang = $this->users->langOf($adminId);
            $this->api->forwardMessage($adminId, $ctx->fromId(), $ctx->messageId());
            $this->api->withLang($adminLang, fn () => $this->api->sendText(
                UserView::contactNotify($ctx->fromId(), $ctx->firstName(), $adminLang),
                PanelView::contactReplyKeyboard($ctx->fromId(), $adminLang),
                null,
                $adminId
            ));
        } elseif ($adminIds !== []) {
            $fwdRequests = [];
            $msgRequests = [];
            foreach ($adminIds as $adminId) {
                $adminLang = $this->users->langOf($adminId);
                $notifyText = Bidi::formatHtml(UserView::contactNotify($ctx->fromId(), $ctx->firstName(), $adminLang), $adminLang);
                $fwdRequests[] = [
                    'method' => 'forwardMessage',
                    'params' => [
                        'chat_id'      => $adminId,
                        'from_chat_id' => $ctx->fromId(),
                        'message_id'   => $ctx->messageId(),
                    ],
                ];
                $msgRequests[] = [
                    'method' => 'sendMessage',
                    'params' => [
                        'chat_id'                  => $adminId,
                        'text'                     => $notifyText,
                        'reply_markup'             => PanelView::contactReplyKeyboard($ctx->fromId(), $adminLang),
                        'parse_mode'               => 'HTML',
                        'disable_web_page_preview' => true,
                    ],
                ];
            }
            $concurrency = min(10, count($adminIds));
            $this->api->callBatch($fwdRequests, $concurrency);
            $this->api->callBatch($msgRequests, $concurrency);
        }
    }

    public function langMenu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $kb = Keyboard::inline([[
            ['text' => '🇮🇷 فارسی', 'callback_data' => 'lang|fa'],
            ['text' => '🇬🇧 English', 'callback_data' => 'lang|en'],
        ]]);
        $this->api->sendText(Lang::t('lang_choose', $lang), $kb, null, $ctx->chatId());
    }

    public function langSet(Context $ctx): void
    {
        $lang = Lang::normalize(substr($ctx->data(), 5));
        $this->features->setUserLang($ctx->fromId(), $lang);
        $ctx->setLang($lang);
        $this->api->setDirectionLang($lang);
        $this->api->answerCallback($ctx->callbackId(), Lang::t('lang_switched', $lang));

        $buttons = $this->config->get('user_buttons', []);
        $kb = UserView::mainKeyboard(
            is_array($buttons) ? $buttons : [],
            $this->settings->flag('top_active'),
            $this->settings->flag('contact_active'),
            $ctx->isAdmin,
            $this->settings->flag('public_upload'),
            $lang
        );
        $this->api->sendText(Lang::t('lang_switched', $lang), $kb, null, $ctx->chatId());
    }

    public function sendHome(Context $ctx): void
    {
        $lang = $ctx->lang();
        if ($ctx->isAdmin || $this->locks->joinOk($ctx->fromId())) {
            $rawStart = trim((string)$this->settings->get('start_text', ''));
            $defaultTexts = (array)$this->config->get('default_texts', []);
            $stockFaStart = trim((string)($defaultTexts['start'] ?? ''));
            if ($rawStart === '' || ($lang === 'en' && $rawStart === $stockFaStart)) {
                $text = Lang::t('default_start', $lang);
            } else {
                $text = $rawStart;
            }
            $buttons = $this->config->get('user_buttons', []);
            $kb = UserView::mainKeyboard(
                is_array($buttons) ? $buttons : [],
                $this->settings->flag('top_active'),
                $this->settings->flag('contact_active'),
                $ctx->isAdmin,
                $this->settings->flag('public_upload'),
                $lang
            );
            $this->api->sendText($ctx->fill($text), $kb, null, $ctx->chatId());
            return;
        }
        $key = $this->locks->joinKeyboard(Channel::joinConfirmData(), $lang);
        $this->api->sendText(Lang::t('join_prompt', $lang), $key, null, $ctx->chatId());
    }
}
