<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\Auth;
use Uploderbot\Core\Context;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\User\UserRepository;
use Uploderbot\Shared\Lang;

/**
 * مسدودسازی / آزادسازی کاربران (دوزبانه FA + EN)
 */
final class BlockController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly Auth $auth,
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
        private readonly LogGroupService $logGroup,
    ) {}

    public function askBan(Context $ctx): void
    {
        $this->ask($ctx, 'yes');
    }

    public function askUnban(Context $ctx): void
    {
        $this->ask($ctx, 'no');
    }

    private function ask(Context $ctx, string $mode): void
    {
        $lang = $ctx->lang();
        $ctx->setStep('block|' . $mode);
        $this->api->sendText(Lang::t('ban_ask_id', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function save(Context $ctx): void
    {
        $lang = $ctx->lang();
        $mode = explode('|', $ctx->step())[1] ?? 'yes';
        if (!in_array($mode, ['yes', 'no'], true)) {
            $mode = 'yes';
        }
        $text = $ctx->text();
        if (!ctype_digit($text) || (int)$text <= 0) {
            $this->api->sendText(Lang::t('err_latin_digits', $lang), null, null, $ctx->chatId());
            return;
        }
        $targetId = (int)$text;
        if ($mode === 'yes' && $this->auth->isOwner($targetId)) {
            $this->api->sendText(Lang::t('ban_owner_forbidden', $lang), null, null, $ctx->chatId());
            return;
        }
        $target = $this->users->find($targetId);
        if ($target === null) {
            $this->api->sendText(Lang::t('ban_user_not_started', $lang), null, null, $ctx->chatId());
            return;
        }
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $currentBan = ($target['ban'] ?? null) === 'yes' ? 'yes' : 'no';
        if ($currentBan === $mode) {
            $this->panel->home($ctx);
            $this->api->sendText(Lang::t('ban_already_done', $lang), $kb, null, $ctx->chatId());
            return;
        }
        $this->users->setBan($targetId, $mode);
        $this->logGroup->logBan($ctx->fromId(), $targetId, $mode === 'yes', $lang);
        $this->panel->home($ctx);
        $msg = Lang::t($mode === 'yes' ? 'ban_done' : 'unban_done', $lang);
        $this->api->sendText($msg, $kb, null, $ctx->chatId());
    }
}
