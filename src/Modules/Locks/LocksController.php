<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Locks;

use Uploderbot\Core\Context;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\PanelService;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;

/**
 * قفل‌های عضویت اجباری (دائمی، زمانی، هدف ممبر) + قفل سین پست (دوزبانه FA + EN)
 */
final class LocksController
{
    public function __construct(
        private readonly Settings $settings,
        private readonly TelegramAPI $api,
        private readonly LockService $locks,
        private readonly PanelService $panel,
    ) {}

    public function menu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->sendText(Lang::t('select_section', $lang), PanelView::lockMenu($lang), null, $ctx->chatId());
    }

    public function menuCb(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $this->api->editText($ctx->messageId(), Lang::t('select_section', $lang), PanelView::lockMenu($lang), $ctx->chatId());
    }

    public function listChannels(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $channels = $this->locks->lockedChannels();
        $key = PanelView::backInline('backch', $lang);
        if ($channels === []) {
            $this->api->editText($ctx->messageId(), Lang::t('lock_list_empty', $lang), $key, $ctx->chatId());
            return;
        }
        $ruleByChannel = [];
        foreach ($this->locks->rules() as $r) {
            $ruleByChannel[(string)$r['channel']] = $r;
        }
        $lines = [];
        foreach ($channels as $ch) {
            $safeCh = htmlspecialchars($ch, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $line = $safeCh;
            if (isset($ruleByChannel[$ch])) {
                $r = $ruleByChannel[$ch];
                if ($r['kind'] === LockRuleRepository::KIND_TIME) {
                    $hrsLeft = max(0, (int)ceil(((int)$r['expires_at'] - time()) / 3600));
                    $line .= Lang::t('lock_hours_left', $lang, ['H' => $hrsLeft]);
                } elseif ($r['kind'] === LockRuleRepository::KIND_MEMBER) {
                    $line .= Lang::t('lock_member_goal', $lang, ['N' => (int)$r['target_count']]);
                }
            }
            $lines[] = $line;
        }
        $this->api->editText($ctx->messageId(), Lang::t('lock_list_header', $lang) . implode("\n", $lines), $key, $ctx->chatId());
    }

    public function addChoice(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $this->api->editText($ctx->messageId(), Lang::t('lock_choose_type', $lang), PanelView::channelTypeChoice($lang), $ctx->chatId());
    }

    public function tempMenu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $this->api->editText($ctx->messageId(), Lang::t('lock_choose_temp', $lang), PanelView::tempLockChoice($lang), $ctx->chatId());
    }

    public function addPublic(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $this->api->deleteMessage($ctx->messageId(), $ctx->chatId());
        $ctx->setStep('addchlock');
        $this->api->sendText(Lang::t('lock_pub_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function addPrivate(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $this->api->deleteMessage($ctx->messageId(), $ctx->chatId());
        $ctx->setStep('privetchannel');
        $this->api->sendText(Lang::t('lock_priv_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function addTimedAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $this->api->deleteMessage($ctx->messageId(), $ctx->chatId());
        $ctx->setStep('timedch');
        $this->api->sendText(Lang::t('lock_timed_ch_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function saveTimedChannel(Context $ctx): void
    {
        $lang = $ctx->lang();
        $raw = $this->extractForwardedChannel($ctx) ?? $ctx->text();
        $ch = $this->validateNewChannelInput($ctx, $raw);
        if ($ch === null) {
            return;
        }
        $ctx->setStep('timedhrs', $ch);
        $this->api->sendText(Lang::t('lock_timed_hrs_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function saveTimedHours(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = $ctx->text();
        if (!ctype_digit($text) || (int)$text <= 0 || (int)$text > 87600) {
            $this->api->sendText(Lang::t('lock_timed_hrs_bad', $lang), null, null, $ctx->chatId());
            return;
        }
        $ch = $ctx->save();
        if ($ch === '') {
            $this->panel->home($ctx);
            return;
        }
        $hours = (int)$text;
        $this->locks->addTimedChannel($ch, $hours);
        $this->panel->home($ctx);
        $safeCh = htmlspecialchars($ch, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->api->sendText(Lang::t('lock_timed_saved', $lang, ['CH' => $safeCh, 'H' => $hours]), null, null, $ctx->chatId());
    }

    public function addMemberAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $this->api->deleteMessage($ctx->messageId(), $ctx->chatId());
        $ctx->setStep('memberch');
        $this->api->sendText(Lang::t('lock_member_ch_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function saveMemberChannel(Context $ctx): void
    {
        $lang = $ctx->lang();
        $raw = $this->extractForwardedChannel($ctx) ?? $ctx->text();
        $ch = $this->validateNewChannelInput($ctx, $raw);
        if ($ch === null) {
            return;
        }
        $ctx->setStep('membercnt', $ch);
        $this->api->sendText(Lang::t('lock_member_cnt_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function saveMemberCount(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = $ctx->text();
        if (!ctype_digit($text) || (int)$text <= 0 || (int)$text > 10000000) {
            $this->api->sendText(Lang::t('lock_member_cnt_bad', $lang), null, null, $ctx->chatId());
            return;
        }
        $ch = $ctx->save();
        if ($ch === '') {
            $this->panel->home($ctx);
            return;
        }
        $target = (int)$text;
        $startCount = $this->locks->addMemberGoalChannel($ch, $target);
        $this->panel->home($ctx);
        $safeCh = htmlspecialchars($ch, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->api->sendText(
            Lang::t('lock_member_saved', $lang, ['CH' => $safeCh, 'TARGET' => $target, 'START' => $startCount]),
            null,
            null,
            $ctx->chatId()
        );
    }

    public function savePublic(Context $ctx): void
    {
        $lang = $ctx->lang();
        $fwd = $this->extractForwardedChannel($ctx);
        $text = $fwd ?? $ctx->text();
        if ($fwd === null && preg_match('/^@[A-Za-z0-9_]+$/', $text) !== 1) {
            $this->api->sendText(Lang::t('lock_pub_bad', $lang), null, null, $ctx->chatId());
            return;
        }
        $ch = $this->validateNewChannelInput($ctx, $text);
        if ($ch === null) {
            return;
        }
        $this->locks->addPermanentChannel($ch);
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('lock_pub_saved', $lang, ['CH' => $ch]), null, null, $ctx->chatId());
    }

    public function savePrivate(Context $ctx): void
    {
        $lang = $ctx->lang();
        $fwd = $this->extractForwardedChannel($ctx);
        $text = $fwd ?? $ctx->text();
        if ($fwd === null && (!ctype_digit($text) || (int)$text <= 0)) {
            $this->api->sendText(Lang::t('lock_priv_bad', $lang), null, null, $ctx->chatId());
            return;
        }
        $key = $this->validateNewChannelInput($ctx, $text);
        if ($key === null) {
            return;
        }
        $this->locks->addPermanentChannel($key);
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('lock_priv_saved', $lang), null, null, $ctx->chatId());
    }

    public function deleteList(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $channels = $this->locks->lockedChannels();
        if ($channels === []) {
            $this->api->editText($ctx->messageId(), Lang::t('lock_del_empty', $lang), null, $ctx->chatId());
            return;
        }
        $rows = [];
        foreach ($channels as $ch) {
            $rows[] = [['text' => (string)$ch, 'callback_data' => 'delchannel|' . $ch]];
        }
        $this->api->editText($ctx->messageId(), Lang::t('lock_del_pick', $lang), Keyboard::inline($rows), $ctx->chatId());
    }

    public function deleteConfirm(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $ch = $ctx->cbSuffix('delchannel|');
        $key = PanelView::confirmInline('backch', 'yesdelchannel|' . $ch, $lang);
        $this->api->editText($ctx->messageId(), Lang::t('lock_del_confirm', $lang), $key, $ctx->chatId());
    }

    public function deleteYes(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $ch = $ctx->cbSuffix('yesdelchannel|');
        if ($ch === '') {
            return;
        }
        $this->locks->removeChannel($ch);
        $this->api->deleteMessage($ctx->messageId(), $ctx->chatId());
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $safeCh = htmlspecialchars($ch, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->api->sendText(Lang::t('lock_del_ok', $lang, ['CH' => $safeCh]), $kb, null, $ctx->chatId());
    }

    public function seenMenu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ctx->setStep(null);
        $this->api->sendText(PanelView::schemaMenuText('seen', $lang), PanelView::seen($this->settings, $lang), null, $ctx->chatId());
    }

    public function seenChannelAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $this->api->deleteMessage($ctx->messageId(), $ctx->chatId());
        $ctx->setStep('seench');
        $this->api->sendText(Lang::t('lock_seen_ch_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function seenChannelSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = $ctx->text();
        if (preg_match('/^@[A-Za-z0-9_]+$/', $text) === 1) {
            if (!$this->api->botIsAdminOf($text)) {
                $this->api->sendText(Lang::t('lock_bot_not_admin', $lang), null, null, $ctx->chatId());
                return;
            }
            $value = $text;
        } elseif (ctype_digit($text) && (int)$text > 0) {
            $key = '-100' . $text;
            if (!$this->api->botIsAdminOf($key)) {
                $this->api->sendText(Lang::t('lock_bot_not_admin', $lang), null, null, $ctx->chatId());
                return;
            }
            $value = (string)(int)$text;
        } else {
            $this->api->sendText(Lang::t('lock_bad_id', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->settings->set(['seen_channel' => $value]);
        $this->panel->notifySettingChanged('seen_channel', $value);
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('lock_seen_saved', $lang), null, null, $ctx->chatId());
    }

    private function validateNewChannelInput(Context $ctx, string $raw): ?string
    {
        $lang = $ctx->lang();
        if (preg_match('/^@[A-Za-z0-9_]+$/', $raw) === 1 || preg_match('/^-100\d+$/', $raw) === 1) {
            $ch = $raw;
        } elseif (ctype_digit($raw) && (int)$raw > 0) {
            $ch = '-100' . $raw;
        } else {
            $this->api->sendText(Lang::t('lock_bad_id_fwd', $lang), null, null, $ctx->chatId());
            return null;
        }
        if (in_array($ch, $this->locks->lockedChannels(), true)) {
            $this->api->sendText(Lang::t('lock_dup_ch', $lang), null, null, $ctx->chatId());
            return null;
        }
        if (!$this->api->botIsAdminOf($ch)) {
            $this->api->sendText(Lang::t('lock_bot_not_admin_2', $lang), null, null, $ctx->chatId());
            return null;
        }
        return $ch;
    }

    private function extractForwardedChannel(Context $ctx): ?string
    {
        $msg = $ctx->message();
        if ($msg === null) {
            return null;
        }
        $chat = $msg->forward_from_chat ?? ($msg->forward_origin->chat ?? null);
        if (!is_object($chat) || ($chat->type ?? '') !== 'channel') {
            return null;
        }
        if (!empty($chat->username)) {
            return '@' . $chat->username;
        }
        if (isset($chat->id)) {
            $id = (string)$chat->id;
            return str_starts_with($id, '-100') ? $id : '-100' . ltrim($id, '-');
        }
        return null;
    }
}
