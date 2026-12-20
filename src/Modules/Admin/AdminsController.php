<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\Context;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\User\UserRepository;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;

/**
 * مدیریت ساب‌ادمین‌ها و نمایندگان — فقط مالک (دوزبانه FA + EN)
 */
final class AdminsController
{
    public function __construct(
        private readonly AdminRepository $admins,
        private readonly UserRepository $users,
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
    ) {}

    public function menu(Context $ctx): void
    {
        $this->render($ctx, false);
    }

    public function menuCb(Context $ctx): void
    {
        $this->api->answerCallback($ctx->callbackId());
        $this->render($ctx, true);
    }

    private function render(Context $ctx, bool $edit): void
    {
        $lang = $ctx->lang();
        if ($edit) {
            $this->api->editText($ctx->messageId(), Lang::t('select_section', $lang), PanelView::adminMenu($lang), $ctx->chatId());
        } else {
            $this->api->sendText(Lang::t('select_section', $lang), PanelView::adminMenu($lang), null, $ctx->chatId());
        }
    }

    public function listAdmins(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $ids = $this->admins->all();
        $key = PanelView::backInline('backadmin', $lang);
        if ($ids === []) {
            $this->api->editText($ctx->messageId(), Lang::t('admin_list_empty', $lang), $key, $ctx->chatId());
            return;
        }
        $out = Lang::t('admin_list_header', $lang);
        foreach ($ids as $id) {
            $out .= "<code>{$id}</code>\n";
        }
        $this->api->editText($ctx->messageId(), $out, $key, $ctx->chatId());
    }

    public function addAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $this->api->deleteMessage($ctx->messageId(), $ctx->chatId());
        $ctx->setStep('addadmin');
        $this->api->sendText(Lang::t('admin_add_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function addSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = $ctx->text();
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        if (!ctype_digit($text) || (int)$text <= 0) {
            $this->api->sendText(Lang::t('admin_only_digits', $lang), null, null, $ctx->chatId());
            return;
        }
        if (!$this->users->exists((int)$text)) {
            $this->api->sendText(Lang::t('admin_not_started', $lang), null, null, $ctx->chatId());
            return;
        }
        if ($this->admins->has((int)$text)) {
            $this->panel->home($ctx);
            $this->api->sendText(Lang::t('admin_already', $lang), $kb, null, $ctx->chatId());
            return;
        }
        $this->admins->add((int)$text);
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('admin_added', $lang, ['UID' => $text]), $kb, null, $ctx->chatId());
    }

    public function deleteList(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $ids = $this->admins->all();
        if ($ids === []) {
            $this->api->editText($ctx->messageId(), Lang::t('admin_list_empty', $lang), null, $ctx->chatId());
            return;
        }
        $rows = [];
        foreach ($ids as $id) {
            $rows[] = [['text' => (string)$id, 'callback_data' => 'deladmin|' . $id]];
        }
        $this->api->editText($ctx->messageId(), Lang::t('admin_del_pick', $lang), Keyboard::inline($rows), $ctx->chatId());
    }

    public function deleteConfirm(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $id = substr($ctx->data(), 9);
        if (!ctype_digit($id) || (int)$id <= 0) {
            return;
        }
        $key = PanelView::confirmInline('backadmin', 'yesdela|' . $id, $lang);
        $this->api->editText($ctx->messageId(), Lang::t('admin_del_confirm', $lang), $key, $ctx->chatId());
    }

    public function deleteYes(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $id = substr($ctx->data(), 8);
        if (!ctype_digit($id) || (int)$id <= 0) {
            return;
        }
        $this->admins->remove((int)$id);
        $this->api->deleteMessage($ctx->messageId(), $ctx->chatId());
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $this->api->sendText(Lang::t('admin_removed', $lang, ['UID' => $id]), $kb, null, $ctx->chatId());
    }

    public function resellerMenu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $resellerIds = $this->users->resellerIds();
        $text = Lang::t('reseller_header', $lang);
        if ($resellerIds === []) {
            $text .= Lang::t('reseller_empty', $lang);
        } else {
            $text .= Lang::t('reseller_list_intro', $lang);
            foreach ($resellerIds as $rid) {
                $text .= "• <code>{$rid}</code>\n";
            }
        }
        $kb = Keyboard::inline([
            [['text' => Lang::t('reseller_toggle_btn', $lang), 'callback_data' => 'reseller_tog_ask']],
        ]);
        $this->api->sendText($text, $kb, null, $ctx->chatId());
    }

    public function resellerAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('reseller_id');
        $this->api->sendText(Lang::t('reseller_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function resellerToggle(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = trim($ctx->text());
        if (!ctype_digit($text) || (int)$text <= 0) {
            $this->api->sendText(Lang::t('admin_only_digits', $lang), null, null, $ctx->chatId());
            return;
        }
        $uid = (int)$text;
        $user = $this->users->find($uid);
        if ($user === null) {
            $this->api->sendText(Lang::t('admin_not_started', $lang), null, null, $ctx->chatId());
            return;
        }
        $next = !empty($user['is_reseller']);
        $this->users->setReseller($uid, !$next);
        $this->panel->home($ctx);
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $msg = Lang::t(!$next ? 'reseller_added' : 'reseller_removed', $lang, ['UID' => $uid]);
        $this->api->sendText($msg, $kb, null, $ctx->chatId());
    }
}
