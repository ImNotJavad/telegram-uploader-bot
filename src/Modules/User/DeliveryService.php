<?php
declare(strict_types=1);

namespace Uploderbot\Modules\User;

use Uploderbot\Core\App;
use Uploderbot\Core\Cache;
use Uploderbot\Core\Context;
use Uploderbot\Core\JobQueue;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Core\PluginManager;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Media\MediaRepository;
use Uploderbot\Modules\User\UserRepository;
use Uploderbot\Modules\Locks\LockService;
use Uploderbot\Modules\Admin\FeatureService;
use Uploderbot\Shared\Jalali;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\TextHelper;
use Uploderbot\Modules\User\UserView;

/**
 * سرویس تحویل رسانه — بررسی انقضا، محدودیت دانلود، پسورد، قفل‌ها، آلبوم چندتایی، تبلیغ قبل/بعد و لایک
 */
final class DeliveryService
{
    public function __construct(
        private readonly App $app,
        private readonly MediaRepository $media,
        private readonly Settings $settings,
        private readonly Cache $cache,
        private readonly JobQueue $jobs,
        private readonly PluginManager $plugins,
        private readonly TelegramAPI $api,
        private readonly LockService $locks,
        private readonly FeatureService $features,
        private readonly UserRepository $users,
    ) {}

    public function deliver(Context $ctx, string $code, bool $skipPassword = false): bool
    {
        $lang = $ctx->lang();
        $files = $this->media->byCode($code);
        if ($files === []) {
            $ctx->clearStep();
            $this->api->sendText(Lang::t('dl_not_found', $lang), null, null, $ctx->fromId());
            return false;
        }
        $canonCode = (string)$files[0]['code'];
        if (!$this->passDeliveryGuards($ctx, $files, $canonCode, $lang, $ctx->fromId(), !$skipPassword, true)) {
            return false;
        }
        return $this->sendFiles($ctx, $files);
    }

    /** @param array<int, array<string, mixed>> $files */
    private function passDeliveryGuards(
        Context $ctx,
        array $files,
        string $code,
        string $lang,
        int|string $replyChatId,
        bool $checkPassword,
        bool $checkSeen,
    ): bool {
        if ($this->plugins->fire('before_delivery', ['app' => $this->app, 'ctx' => $ctx, 'code' => $code, 'files' => $files])) {
            return false;
        }
        $first = $files[0];

        if (!$ctx->isAdmin && ($first['status'] ?? 'approved') !== 'approved') {
            $ctx->clearStep();
            $this->api->sendText(Lang::t('pending_approval', $lang), null, null, $replyChatId);
            return false;
        }
        if ((int)($first['expires_at'] ?? 0) > 0 && time() >= (int)$first['expires_at']) {
            $ctx->clearStep();
            $this->api->sendText(Lang::t('dl_expired', $lang), null, null, $replyChatId);
            return false;
        }
        if ((int)$first['max_dl'] > 0 && (int)$first['downloads'] >= (int)$first['max_dl']) {
            $ctx->clearStep();
            $this->api->sendText(Lang::t('dl_limit_reached', $lang), null, null, $replyChatId);
            return false;
        }
        $password = (string)($first['password'] ?? '');
        if ($checkPassword && $password !== '') {
            $ctx->setStep('getfilepass', $code);
            $this->api->sendText(Lang::t('dl_password_ask', $lang), Keyboard::back($lang), null, $replyChatId);
            return false;
        }

        $isVip = $ctx->isVip();
        if (!$ctx->isAdmin && !$isVip && !$this->locks->joinOk($ctx->fromId())) {
            $key = $this->locks->joinKeyboard("join|{$code}", $lang);
            $this->api->sendText(Lang::t('join_prompt', $lang), $key, null, $replyChatId);
            return false;
        }
        if (!$isVip && !$this->checkReferralLock($ctx, $lang)) {
            return false;
        }

        if ($checkSeen && !$ctx->isAdmin && !$isVip && $this->locks->seenEnabled()) {
            $state = $this->locks->seenState($ctx);
            if ($state === 'none') {
                $this->locks->startSeenWait($ctx, $code);
                $link = $this->locks->seenChannelLink();
                $this->api->sendText(UserView::seenPrompt($link, $lang), UserView::seenConfirmKeyboard($lang), null, $replyChatId);
                return false;
            }
            if ($state === 'waiting') {
                if ($ctx->isCallback()) {
                    $this->api->answerCallback($ctx->callbackId(), Lang::t('seen_wait_alert', $lang), true);
                } else {
                    $this->api->sendText(Lang::t('seen_still_waiting', $lang), null, null, $replyChatId);
                }
                return false;
            }
        }
        return true;
    }

    public function deliverAfterSeen(Context $ctx, string $code): bool
    {
        $lang = $ctx->lang();
        $files = $this->media->byCode($code);
        if ($files === []) {
            $ctx->clearStep();
            $this->api->sendText(Lang::t('dl_not_found', $lang), null, null, $ctx->chatId());
            return false;
        }
        $canonCode = (string)$files[0]['code'];
        if (!$this->passDeliveryGuards($ctx, $files, $canonCode, $lang, $ctx->chatId(), false, false)) {
            return false;
        }
        return $this->sendFiles($ctx, $files);
    }

    private function checkReferralLock(Context $ctx, string $lang): bool
    {
        if ($ctx->isAdmin) {
            return true;
        }
        $minRef = (int)$this->settings->get('ref_lock_min', 0);
        if ($minRef <= 0) {
            return true;
        }
        $have = $this->features->referralCount($ctx->fromId());
        if ($have >= $minRef) {
            return true;
        }
        $bot = ltrim($this->api->botUsername(), '@');
        $refLink = "https://t.me/{$bot}?start=ref_" . $ctx->fromId();
        $this->api->sendText(
            Lang::t('ref_locked', $lang, ['NEED' => $minRef, 'HAVE' => $have, 'LINK' => $refLink]),
            null,
            null,
            $ctx->fromId()
        );
        return false;
    }

    /** @param array<int, array<string, mixed>> $files */
    public function sendFiles(Context $ctx, array $files): bool
    {
        $lang      = $ctx->lang();
        $chatId    = $ctx->fromId();
        $likesOn   = $this->settings->flag('like_active');
        $albumOn   = $this->settings->flag('album');
        $delMode   = (string)$this->settings->get('del_mode', 'off');
        $delTime   = max(0, $this->settings->int('del_time', 30));
        $adPos     = (string)$this->settings->get('ad_position', 'after');
        $code      = (string)$files[0]['code'];
        $itemCount = count($files);
        $nextDl = $this->media->reserveDownload($code);
        if ($nextDl === null) {
            $ctx->clearStep();
            $this->api->sendText(Lang::t('dl_limit_reached', $lang), null, null, $chatId);
            return false;
        }

        $isVip = $ctx->isVip();
        if ($adPos === 'before' && !$isVip) {
            $this->sendConfiguredAd($ctx, $chatId);
        }

        $noticeId = null;
        if ($delMode === 'edit' && $delTime > 0) {
            $notice = $this->api->sendText(UserView::editNotice($delTime, $lang), null, null, $chatId);
            $noticeId = $notice->result->message_id ?? null;
        }

        $sentIds = [];
        $types = array_column($files, 'type');
        if ($albumOn && !$likesOn && count($files) > 1 && !array_diff($types, ['photo', 'video'])) {
            foreach (array_chunk($files, 10) as $chunkIdx => $chunk) {
                if (count($chunk) >= 2) {
                    $media = [];
                    foreach ($chunk as $i => $f) {
                        $item = ['type' => (string)$f['type'], 'media' => (string)$f['file_id']];
                        if ($chunkIdx === 0 && $i === 0 && !empty($f['caption'])) {
                            $item['caption'] = $this->formatCaption((string)$f['caption'], $nextDl, $f, $itemCount, $lang);
                            $item['parse_mode'] = 'HTML';
                        }
                        $media[] = $item;
                    }
                    $res = $this->api->sendAlbum($chatId, $media);
                    if ($res && !empty($res->ok) && is_array($res->result)) {
                        foreach ($res->result as $msg) {
                            if (isset($msg->message_id)) {
                                $sentIds[] = (int)$msg->message_id;
                            }
                        }
                    }
                } else {
                    $f = $chunk[0];
                    $extra = [];
                    if ($chunkIdx === 0 && !empty($f['caption'])) {
                        $extra['caption'] = $this->formatCaption((string)$f['caption'], $nextDl, $f, $itemCount, $lang);
                        $extra['parse_mode'] = 'HTML';
                    }
                    $res = $this->api->sendMedia((string)$f['type'], $chatId, (string)$f['file_id'], $extra);
                    if ($res && !empty($res->ok) && isset($res->result->message_id)) {
                        $sentIds[] = (int)$res->result->message_id;
                    }
                }
            }
        }

        if ($sentIds === []) {
            $last = count($files) - 1;
            foreach ($files as $i => $f) {
                $extra = [];
                if (!empty($f['caption'])) {
                    $extra['caption'] = $this->formatCaption((string)$f['caption'], $nextDl, $f, $itemCount, $lang);
                    $extra['parse_mode'] = 'HTML';
                }
                if (!empty($f['thumb']) && in_array($f['type'], ['document', 'video'], true)) {
                    $extra['thumbnail'] = (string)$f['thumb'];
                }
                if ($likesOn && $i === $last) {
                    $extra['reply_markup'] = UserView::likeKeyboard((int)$f['id'], (int)$f['likes'], (int)$f['dislikes'], $code, $lang);
                } elseif (!$likesOn && $i === $last) {
                    $extra['reply_markup'] = Keyboard::inline([[
                        ['text' => Lang::t('fav_btn', $lang), 'callback_data' => "fav|{$code}"],
                        ['text' => Lang::t('report_btn', $lang), 'callback_data' => "report|{$code}"],
                    ]]);
                }
                $res = $this->api->sendMedia((string)$f['type'], $chatId, (string)$f['file_id'], $extra);
                if ($res && !empty($res->ok) && isset($res->result->message_id)) {
                    $sentIds[] = (int)$res->result->message_id;
                } else {
                    $this->api->sendText(Lang::t('send_one_failed', $lang), null, null, $chatId);
                }
            }
        }

        if ($sentIds === []) {
            $this->media->releaseDownload($code);
            if ($noticeId !== null) {
                $this->api->deleteMessage((int)$noticeId, $chatId);
            }
            $this->api->sendText(Lang::t('send_error', $lang), null, null, $chatId);
            return false;
        }
        $this->features->recordDownload($ctx->fromId(), $code);

        if ($delMode !== 'off' && $delTime > 0) {
            $due = time() + $delTime;
            foreach ($sentIds as $mid) {
                $this->jobs->enqueue(JobQueue::TYPE_DELETE_MSG, [
                    'chat_id'    => $chatId,
                    'message_id' => $mid,
                ], $due);
            }
            if ($noticeId !== null) {
                $this->jobs->enqueue(JobQueue::TYPE_EDIT_NOTICE, [
                    'chat_id'    => $chatId,
                    'message_id' => (int)$noticeId,
                ], $due);
            }
            if ($delMode === 'delete') {
                $this->api->sendText(UserView::deleteNotice($delTime, $lang), null, (int)end($sentIds), $chatId);
            }
        }

        if ($adPos !== 'before' && !$isVip) {
            $this->sendConfiguredAd($ctx, $chatId);
        }

        if ($this->settings->flag('top_active')) {
            $this->cache->deleteByPrefix('top_msg:');
        }
        $ctx->clearStep();

        $this->plugins->fire('after_delivery', [
            'app' => $this->app, 'ctx' => $ctx, 'code' => $code, 'sent_ids' => $sentIds,
        ]);
        return true;
    }

    public function handleLike(Context $ctx, bool $isLike): void
    {
        $rowId = (int)(explode('|', $ctx->data())[1] ?? 0);
        if ($rowId <= 0) {
            return;
        }
        $lang = $ctx->lang();

        $res = $this->media->addLike($rowId, $ctx->fromId(), $isLike);
        if ($res['status'] === 'not_found') {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('like_not_found', $lang), true);
            return;
        }
        if ($res['status'] === 'duplicate') {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('already_liked', $lang), true);
            return;
        }

        $likes = (int)($res['likes'] ?? 0);
        $dislikes = (int)($res['dislikes'] ?? 0);
        $code = (string)($res['file']['code'] ?? '');
        $this->api->answerCallback($ctx->callbackId(), Lang::t($isLike ? 'liked' : 'disliked', $lang));
        $this->api->editReplyMarkup(
            $ctx->messageId(),
            UserView::likeKeyboard($rowId, $likes, $dislikes, $code, $lang),
            $ctx->chatId()
        );

        $this->plugins->fire('media.liked', [
            'app' => $this->app, 'ctx' => $ctx, 'media' => $res['file'], 'is_like' => $isLike,
        ]);
    }

    private function sendConfiguredAd(Context $ctx, int $chatId): void
    {
        if (!$this->settings->flag('ad_active')) {
            return;
        }
        $adMsgChat = $this->settings->int('ad_msg_chat', 0);
        $adMsgId   = $this->settings->int('ad_msg_id', 0);
        if ($adMsgId > 0 && $adMsgChat !== 0) {
            $this->api->copyMessage($chatId, $adMsgChat, $adMsgId);
            return;
        }
        $adText = (string)$this->settings->get('ad_text', '');
        if ($adText !== '') {
            $this->api->sendText($ctx->fill($adText), null, null, $chatId);
        }
    }

    /** @param array<string, mixed> $file */
    private function formatCaption(string $caption, int $downloads, array $file = [], int $count = 1, string $lang = 'fa'): string
    {
        $date = $lang === 'en' ? date('Y-m-d') : Jalali::date('Y/m/d');
        $formatted = str_replace(
            ['{DOWNLOADS}', '{DL}', '{TYPE}', '{SIZE}', '{COUNT}', '{DATE}'],
            [
                (string)$downloads,
                (string)$downloads,
                TextHelper::typeLabel((string)($file['type'] ?? 'document'), $lang),
                (string)($file['size'] ?? ''),
                (string)$count,
                $date,
            ],
            $caption
        );
        if (mb_strlen($formatted, 'UTF-8') > 1024) {
            $plain = strip_tags($formatted);
            $formatted = mb_substr($plain, 0, 1023, 'UTF-8') . '…';
        }
        return $formatted;
    }
}
