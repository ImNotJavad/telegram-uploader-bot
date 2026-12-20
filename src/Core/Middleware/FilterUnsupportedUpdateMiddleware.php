<?php
declare(strict_types=1);

namespace Uploderbot\Core\Middleware;

use Uploderbot\Shared\Keyboard;
use Uploderbot\Core\MiddlewareInterface;
use Uploderbot\Core\Update;
use Uploderbot\Core\UpdatePipelineContext;
use Uploderbot\Shared\Enums\UpdateType;
use Uploderbot\Shared\Lang;

/**
 * فیلتر آپدیت‌های نامعتبر/گروهی و پردازش رویداد خروج کاربر از چنل
 */
final class FilterUnsupportedUpdateMiddleware implements MiddlewareInterface
{
    public function process(UpdatePipelineContext $state, callable $next): void
    {
        $update = $state->update;
        if ($update->typeEnum() === UpdateType::ChatMember) {
            $this->handleLeftWarn($state, $update);
            return;
        }
        if ($update->typeEnum() === UpdateType::MyChatMember || $update->isEmpty()) {
            return;
        }
        if ($update->isInlineQuery()) {
            if ($update->fromId() <= 0) {
                return;
            }
            $next();
            return;
        }
        if (($update->isMessage() || $update->isCallback()) && ($update->fromId() <= 0 || $update->chatId() === 0)) {
            return;
        }
        $chatType = $update->chatType();
        if (($update->isMessage() || $update->isCallback()) && $chatType !== '' && $chatType !== 'private') {
            return;
        }
        $next();
    }

    private function handleLeftWarn(UpdatePipelineContext $state, Update $update): void
    {
        $app = $state->app;
        $cm = $update->chatMemberUpdate();
        $member = $cm->new_chat_member ?? null;
        $chat = $cm->chat ?? null;
        if ($member === null) {
            return;
        }
        $status = (string)($member->status ?? '');
        $targetId = (int)($member->user->id ?? ($cm->from->id ?? 0));
        if ($targetId <= 0) {
            return;
        }

        $isJoining = in_array($status, ['member', 'administrator', 'creator'], true)
            || ($status === 'restricted' && !empty($member->is_member));
        if ($isJoining) {
            if ($app->users()->exists($targetId)) {
                $app->users()->clearLeft($targetId);
            }
            $app->cache()->deleteByPrefix("join_ok:{$targetId}:");
            return;
        }

        $isLeaving = in_array($status, ['left', 'kicked'], true)
            || ($status === 'restricted' && isset($member->is_member) && !$member->is_member);
        if (!$isLeaving) {
            return;
        }

        $exists = $app->users()->exists($targetId);
        if ($exists) {
            $app->users()->markLeft($targetId);
            $app->cache()->deleteByPrefix("join_ok:{$targetId}:");
        }
        if ($status !== 'left' || !$exists || !$app->settings()->flag('left_active')) {
            return;
        }
        $targetLang = $app->users()->langOf($targetId);
        $rawLeft = trim((string)($app->settings()->get('lefts') ?? ''));
        $stockLeftFa = trim((string)($app->config()->get('default_texts', [])['lefts'] ?? ''));
        $leftText = ($rawLeft === '' || ($targetLang === 'en' && $rawLeft === $stockLeftFa))
            ? Lang::t('default_lefts', $targetLang)
            : $rawLeft;
        $key = null;
        if (!empty($chat->username)) {
            $key = Keyboard::inline([[['text' => Lang::t('left_join_btn', $targetLang), 'url' => 'https://t.me/' . $chat->username]]]);
        }
        $app->api()->withLang($targetLang, static fn () => $app->api()->sendText($leftText, $key, null, $targetId));
    }
}
