<?php
declare(strict_types=1);

namespace Uploderbot\Modules\User;

use Uploderbot\Core\Context;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\FeatureService;
use Uploderbot\Modules\Locks\LockService;
use Uploderbot\Modules\Media\MediaRepository;
use Uploderbot\Shared\Lang;

/**
 * کنترلر تحویل فایل، رمز عبور، قفل جوین/سین و لایک رسانه
 */
final class DownloadController
{
    public function __construct(
        private readonly DeliveryService $delivery,
        private readonly LockService $locks,
        private readonly MediaRepository $media,
        private readonly TelegramAPI $api,
        private readonly FeatureService $features,
        private readonly StartController $start,
    ) {}

    /** @param array<int, string> $matches */
    public function dlCommand(Context $ctx, array $matches): void
    {
        $ctx->clearStep();
        $this->delivery->deliver($ctx, (string)($matches[2] ?? ''));
    }

    public function join(Context $ctx): void
    {
        $code = substr($ctx->data(), 5);

        if (!$ctx->isAdmin && !$this->locks->joinOk($ctx->fromId())) {
            $lang = $ctx->lang();
            $this->api->answerCallback($ctx->callbackId());
            $key = $this->locks->joinKeyboard("join|{$code}", $lang);
            $this->api->sendText(Lang::t('join_prompt', $lang), $key, null, $ctx->fromId());
            return;
        }

        $this->api->answerCallback($ctx->callbackId());
        $this->api->deleteMessage($ctx->messageId(), $ctx->chatId());
        if ($code !== '') {
            $this->delivery->deliver($ctx, $code);
            return;
        }
        $this->start->sendHome($ctx);
    }

    public function like(Context $ctx): void
    {
        $this->delivery->handleLike($ctx, true);
    }

    public function dislike(Context $ctx): void
    {
        $this->delivery->handleLike($ctx, false);
    }

    public function passwordSubmit(Context $ctx): void
    {
        $code = $ctx->save();
        if ($code === '') {
            $ctx->clearStep();
            return;
        }
        $file = $this->media->firstByCode($code);
        if ($file === null) {
            $ctx->clearStep();
            $this->api->sendText(Lang::t('dl_not_found', $ctx->lang()), null, null, $ctx->chatId());
            return;
        }
        $storedPassword = (string)($file['password'] ?? '');
        $submittedPassword = $ctx->text();
        $passwordInfo = password_get_info($storedPassword);
        $isHashed = ($passwordInfo['algo'] ?? null) !== null;
        $matches = $submittedPassword !== '' && ($isHashed
            ? password_verify($submittedPassword, $storedPassword)
            : hash_equals($storedPassword, $submittedPassword));
        if (!$matches) {
            $lang = $ctx->lang();
            $this->api->sendText(Lang::t('dl_password_wrong', $lang), null, null, $ctx->chatId());
            return;
        }
        if (!$isHashed) {
            $this->media->updateByCode($code, ['password' => password_hash($submittedPassword, PASSWORD_DEFAULT)]);
        }
        $this->delivery->deliver($ctx, $code, true);
    }

    public function seenConfirm(Context $ctx): void
    {
        if ($ctx->step() !== 'seenwait') {
            return;
        }
        if ($this->locks->seenState($ctx) === 'waiting') {
            $this->api->sendText(Lang::t('seen_still_waiting', $ctx->lang()), null, null, $ctx->chatId());
            return;
        }
        $code = $this->locks->seenCode($ctx);
        if ($code === '') {
            $ctx->clearStep();
            return;
        }
        $this->delivery->deliverAfterSeen($ctx, $code);
    }

    public function seenConfirmStep(Context $ctx): void
    {
        if (!Lang::matches($ctx->text(), 'btn_seen_confirm')) {
            return;
        }
        $this->seenConfirm($ctx);
    }
}
