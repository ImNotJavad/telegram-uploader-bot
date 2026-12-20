<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Broadcast;

use Uploderbot\Core\Context;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Core\UserState;
use Uploderbot\Modules\Admin\PanelService;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;

/**
 * ارسال همگانی (کپی/فوروارد) — صف بر پایه BroadcastService (دوزبانه FA + EN)
 */
final class BroadcastController
{
    public function __construct(
        private readonly BroadcastService $broadcast,
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
    ) {}

    public function copyAsk(Context $ctx): void
    {
        $this->ask($ctx, 'copy');
    }

    public function forwardAsk(Context $ctx): void
    {
        $this->ask($ctx, 'forward');
    }

    private function ask(Context $ctx, string $mode): void
    {
        $lang = $ctx->lang();
        if ($this->broadcast->isRunning()) {
            $this->api->sendText(Lang::t('bc_running', $lang), null, null, $ctx->chatId());
            return;
        }
        $ctx->setState('sendall_' . $mode . '_users', ['posts' => []]);
        $this->api->sendText(
            $this->askMessage($mode, 'users', $lang),
            $this->targetKeyboard($mode, 'users', $lang),
            null,
            $ctx->chatId()
        );
    }

    public function setTarget(Context $ctx): void
    {
        $lang = $ctx->lang();
        $parts = explode('|', $ctx->data());
        $mode = in_array($parts[1] ?? '', ['copy', 'forward'], true) ? $parts[1] : 'copy';
        $target = in_array($parts[2] ?? '', ['users', 'admins', 'resellers'], true) ? $parts[2] : 'users';

        $state = UserState::decode($ctx->save());
        $posts = is_array($state['posts'] ?? null) ? $state['posts'] : [];
        $ctx->setState("sendall_{$mode}_{$target}", ['posts' => $posts]);

        $targetLabel = $this->targetLabel($target, $lang);
        $this->api->answerCallback($ctx->callbackId(), Lang::t('bc_target_set', $lang, ['TARGET' => $targetLabel]), false);
        $this->api->editText(
            $ctx->messageId(),
            $this->askMessage($mode, $target, $lang),
            $this->targetKeyboard($mode, $target, $lang),
            $ctx->chatId()
        );
    }

    private function targetLabel(string $target, string $lang): string
    {
        return Lang::t(match ($target) {
            'admins'    => 'bc_target_admins',
            'resellers' => 'bc_target_resellers',
            default     => 'bc_target_users',
        }, $lang);
    }

    private function askMessage(string $mode, string $target, string $lang): string
    {
        return Lang::t('bc_ask', $lang, [
            'TYPE'   => Lang::t($mode === 'copy' ? 'bc_type_copy' : 'bc_type_forward', $lang),
            'TARGET' => $this->targetLabel($target, $lang),
        ]);
    }

    private function targetKeyboard(string $mode, string $target, string $lang): string
    {
        return Keyboard::inline([[
            ['text' => Lang::t('bc_btn_users', $lang) . ($target === 'users' ? ' ✓' : ''), 'callback_data' => "bc_target|{$mode}|users"],
            ['text' => Lang::t('bc_btn_admins', $lang) . ($target === 'admins' ? ' ✓' : ''), 'callback_data' => "bc_target|{$mode}|admins"],
            ['text' => Lang::t('bc_btn_resellers', $lang) . ($target === 'resellers' ? ' ✓' : ''), 'callback_data' => "bc_target|{$mode}|resellers"],
        ]]);
    }

    public function sourceReceived(Context $ctx): void
    {
        $lang = $ctx->lang();
        if ($this->broadcast->isRunning()) {
            $this->panel->home($ctx);
            $this->api->sendText(Lang::t('bc_running', $lang), null, null, $ctx->chatId());
            return;
        }
        $parts = explode('_', $ctx->step());
        $rawMode = $parts[1] ?? 'copy';
        $mode = in_array($rawMode, ['copy', 'forward'], true) ? $rawMode : 'copy';
        $target = $parts[2] ?? '';

        if ($target === '') {
            $meta = $this->broadcast->enqueue($mode, $ctx->fromId(), $ctx->messageId());
            $this->panel->home($ctx);
            $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
            $this->api->sendText(
                BroadcastView::broadcastQueued($meta['total'], $meta['minutes'], $meta['batch'], $lang),
                $kb,
                null,
                $ctx->chatId()
            );
            return;
        }

        $state = UserState::decode($ctx->save());
        $posts = is_array($state['posts'] ?? null) ? $state['posts'] : [];

        if (trim($ctx->text()) === '/send') {
            if ($posts === []) {
                $this->api->sendText(Lang::t('bc_no_posts', $lang), null, null, $ctx->chatId());
                return;
            }
            $meta = $this->broadcast->enqueueMulti($mode, $target, $posts, $ctx->fromId());
            $this->panel->home($ctx);
            $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
            if ($meta['total'] === 0) {
                $this->api->sendText(Lang::t('bc_no_audience', $lang), $kb, null, $ctx->chatId());
                return;
            }
            $this->api->sendText(
                BroadcastView::broadcastQueued($meta['total'], $meta['minutes'], $meta['batch'], $lang),
                $kb,
                null,
                $ctx->chatId()
            );
            return;
        }

        if (count($posts) >= 5) {
            $this->api->sendText(Lang::t('bc_max_posts', $lang), null, null, $ctx->chatId());
            return;
        }

        $posts[] = ['from_chat' => $ctx->fromId(), 'message_id' => $ctx->messageId()];
        $ctx->setStatePayload(['posts' => $posts]);
        $n = count($posts);
        $this->api->sendText(
            Lang::t('bc_post_saved', $lang, ['N' => $n]),
            PanelView::back($lang),
            null,
            $ctx->chatId()
        );
    }

    public function cancel(Context $ctx): void
    {
        $lang = $ctx->lang();
        if (!$this->broadcast->cancel()) {
            $this->api->sendText(Lang::t('bc_not_running', $lang), null, null, $ctx->chatId());
            return;
        }
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        $this->api->sendText(Lang::t('bc_cancelled', $lang), $kb, null, $ctx->chatId());
    }
}
