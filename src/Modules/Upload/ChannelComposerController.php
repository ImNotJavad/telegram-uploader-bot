<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Upload;

use Uploderbot\Core\Cache;
use Uploderbot\Core\Context;
use Uploderbot\Core\JobQueue;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\PanelService;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Modules\Media\MediaRepository;
use Uploderbot\Shared\Jalali;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;

/**
 * کنترلر پست‌ساز پیشرفته کانال + تنظیم سریع پسورد و تامنیل پس از آپلود (دوزبانه FA + EN)
 */
final class ChannelComposerController
{
    public function __construct(
        private readonly Cache $cache,
        private readonly JobQueue $jobs,
        private readonly MediaRepository $media,
        private readonly Settings $settings,
        private readonly TelegramAPI $api,
        private readonly UploadService $upload,
        private readonly PanelService $panel,
    ) {}

    public function sendToChannel(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = substr($ctx->data(), 5);
        if ((string)$this->settings->get('media_channel', '') === '') {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('ch_not_set_alert', $lang), true);
            return;
        }
        $this->api->answerCallback($ctx->callbackId(), Lang::t('ch_sent_toast', $lang));
        $this->upload->postToMediaChannel($code, [], 0, $lang);
    }

    public function passwordAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('pass|' . substr($ctx->data(), 9));
        $this->api->sendText(Lang::t('pass_ask_inline', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function passwordSet(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = explode('|', $ctx->step())[1] ?? '';
        $text = $ctx->text();
        if ($text === '') {
            return;
        }
        if (mb_strlen($text) > 10) {
            $this->api->sendText(Lang::t('pass_too_long', $lang), null, null, $ctx->chatId());
            return;
        }
        if ($this->media->firstByCode($code) === null) {
            $this->panel->home($ctx);
            return;
        }
        $this->media->updateByCode($code, ['password' => password_hash($text, PASSWORD_DEFAULT)]);
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('pass_set_ok', $lang, ['CODE' => $code]), $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId());
    }

    public function passwordDelete(Context $ctx): void
    {
        $this->media->updateByCode(substr($ctx->data(), 8), ['password' => null]);
        $this->api->answerCallback($ctx->callbackId(), Lang::t('pass_deleted_toast', $ctx->lang()), true);
    }

    public function thumbAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('thumb|' . substr($ctx->data(), 6));
        $this->api->sendText(Lang::t('thumb_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function thumbSet(Context $ctx): void
    {
        $lang = $ctx->lang();
        $message = $ctx->message();
        $photo = $message->photo ?? null;
        if ($message === null || !is_array($photo) || !isset($photo[0]->file_id)) {
            $this->api->sendText(Lang::t('thumb_only_photo', $lang), null, null, $ctx->chatId());
            return;
        }
        $code = explode('|', $ctx->step())[1] ?? '';
        if ($code === '' || $this->media->countByCode($code) === 0) {
            $this->panel->home($ctx);
            return;
        }
        $this->media->updateByCode($code, ['thumb' => (string)$photo[0]->file_id]);
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('thumb_set_ok', $lang, ['CODE' => $code]), $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId());
    }

    public function thumbDelete(Context $ctx): void
    {
        $this->media->updateByCode(substr($ctx->data(), 9), ['thumb' => null]);
        $this->api->answerCallback($ctx->callbackId(), Lang::t('thumb_deleted_toast', $ctx->lang()), true);
    }

    public function advSendMenu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = $ctx->cbSuffix('advsend|');
        if ($code === '' || $this->media->countByCode($code) === 0) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('like_not_found', $lang), true);
            return;
        }
        $this->api->answerCallback($ctx->callbackId());
        $this->renderAdvComposer($ctx->chatId(), $ctx->messageId(), $code, $this->getAdvDraft($ctx->fromId(), $code), true, $lang);
    }

    public function advSendBtnAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = $ctx->cbSuffix('advbtn|');
        if ($code === '' || $this->media->countByCode($code) === 0) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('like_not_found', $lang), true);
            return;
        }
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('advbtn_in|' . $code);
        $this->api->sendText(Lang::t('adv_btn_ask', $lang, ['CODE' => $code]), PanelView::back($lang), null, $ctx->chatId());
    }

    public function advSendBtnSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = explode('|', $ctx->step())[1] ?? '';
        $parts = array_map('trim', explode('|', $ctx->text(), 2));
        $label = $parts[0] ?? '';
        $url = $parts[1] ?? '';
        if ($label === '' || preg_match('#^https?://\S+$#i', $url) !== 1) {
            $this->api->sendText(Lang::t('adv_btn_bad_fmt', $lang), null, null, $ctx->chatId());
            return;
        }
        $draft = $this->getAdvDraft($ctx->fromId(), $code);
        $draft['buttons'][] = ['text' => mb_substr($label, 0, 40), 'url' => $url];
        $this->saveAdvDraft($ctx->fromId(), $code, $draft);
        $this->panel->home($ctx);
        $this->renderAdvComposer($ctx->chatId(), 0, $code, $draft, false, $lang);
    }

    public function advSendAutoDel(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = $ctx->cbSuffix('advautodel|');
        $draft = $this->getAdvDraft($ctx->fromId(), $code);
        $draft['auto_del'] = match ((int)($draft['auto_del'] ?? 0)) {
            0     => 3600,
            3600  => 21600,
            21600 => 86400,
            default => 0,
        };
        $this->saveAdvDraft($ctx->fromId(), $code, $draft);
        $this->api->answerCallback($ctx->callbackId());
        $this->renderAdvComposer($ctx->chatId(), $ctx->messageId(), $code, $draft, true, $lang);
    }

    public function advSendPublish(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = $ctx->cbSuffix('advgo|');
        if ((string)$this->settings->get('media_channel', '') === '') {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('ch_not_set_short', $lang), true);
            return;
        }
        $draft = $this->getAdvDraft($ctx->fromId(), $code);
        $this->upload->postToMediaChannel($code, $draft['buttons'], (int)$draft['auto_del'], $lang);
        $this->cache->forget('advsend:' . $ctx->fromId() . ':' . $code);
        $this->api->answerCallback($ctx->callbackId(), Lang::t('adv_published_toast', $lang));
        $this->api->editText($ctx->messageId(), Lang::t('adv_published_msg', $lang, ['CODE' => $code]), null, $ctx->chatId());
    }

    public function advSendSchedAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = $ctx->cbSuffix('advsched|');
        if ($code === '' || $this->media->countByCode($code) === 0) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('like_not_found', $lang), true);
            return;
        }
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('advsched_in|' . $code);
        $this->api->sendText(Lang::t('adv_sched_ask', $lang, ['CODE' => $code]), PanelView::back($lang), null, $ctx->chatId());
    }

    public function advSendSchedSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = explode('|', $ctx->step())[1] ?? '';
        $dueAt = $this->parseScheduleTime($ctx->text());
        if ($dueAt === null) {
            $this->api->sendText(Lang::t('adv_sched_bad_fmt', $lang), null, null, $ctx->chatId());
            return;
        }
        $draft = $this->getAdvDraft($ctx->fromId(), $code);
        $this->jobs->enqueue(JobQueue::TYPE_SCHED_CHANNEL, [
            'code'        => $code,
            'admin_id'    => $ctx->fromId(),
            'buttons'     => $draft['buttons'],
            'auto_delete' => (int)$draft['auto_del'],
        ], $dueAt);
        $this->cache->forget('advsend:' . $ctx->fromId() . ':' . $code);
        $this->panel->home($ctx);
        $this->api->sendText(
            Lang::t('adv_sched_ok', $lang, ['CODE' => $code, 'TIME' => date('Y-m-d H:i', $dueAt)]),
            $this->panel->homeKeyboard($ctx->isOwner, $lang),
            null,
            $ctx->chatId()
        );
    }

    /** @return array{buttons: list<array{text: string, url: string}>, auto_del: int} */
    private function getAdvDraft(int $uid, string $code): array
    {
        $raw = $this->cache->get('advsend:' . $uid . ':' . $code);
        $dec = $raw !== null ? json_decode($raw, true) : null;
        return [
            'buttons'  => is_array($dec['buttons'] ?? null) ? array_values($dec['buttons']) : [],
            'auto_del' => (int)($dec['auto_del'] ?? 0),
        ];
    }

    /** @param array{buttons: list<array{text: string, url: string}>, auto_del: int} $draft */
    private function saveAdvDraft(int $uid, string $code, array $draft): void
    {
        $this->cache->set('advsend:' . $uid . ':' . $code, (string)json_encode($draft, JSON_UNESCAPED_UNICODE), 3600);
    }

    /** @param array{buttons: list<array{text: string, url: string}>, auto_del: int} $draft */
    private function renderAdvComposer(int $chatId, int $msgId, string $code, array $draft, bool $edit, string $lang): void
    {
        $btnCount = count($draft['buttons']);
        $autoSec = (int)$draft['auto_del'];
        $autoLabel = $autoSec > 0
            ? Lang::t('adv_autodel_hours', $lang, ['H' => (int)($autoSec / 3600)])
            : Lang::t('adv_autodel_off', $lang);
        $text = Lang::t('adv_composer_text', $lang, [
            'CODE' => $code,
            'BTNS' => $btnCount,
            'AUTO' => $autoLabel,
        ]);
        $kb = Keyboard::inline([
            [
                ['text' => Lang::t('adv_add_btn', $lang), 'callback_data' => 'advbtn|' . $code],
                ['text' => Lang::t('adv_autodel_btn', $lang, ['LABEL' => $autoLabel]), 'callback_data' => 'advautodel|' . $code],
            ],
            [
                ['text' => Lang::t('adv_sched_btn', $lang), 'callback_data' => 'advsched|' . $code],
                ['text' => Lang::t('adv_publish_btn', $lang), 'callback_data' => 'advgo|' . $code],
            ],
        ]);
        if ($edit && $msgId > 0) {
            $this->api->editText($msgId, $text, $kb, $chatId);
        } else {
            $this->api->sendText($text, $kb, null, $chatId);
        }
    }

    private function parseScheduleTime(string $raw): ?int
    {
        $t = strtolower(trim($raw));
        $now = time();
        if (preg_match('/^(\d+)(m|h|d)$/', $t, $m)) {
            $mult = match ($m[2]) {
                'm' => 60,
                'h' => 3600,
                'd' => 86400,
            };
            $due = $now + ((int)$m[1] * $mult);
            return $due > $now ? $due : null;
        }
        // پشتیبانی از تاریخ میلادی (YYYY-MM-DD HH:MM) برای کاربران انگلیسی‌زبان
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})\s+(\d{1,2}):(\d{1,2})$/', $t, $m)) {
            $ts = mktime((int)$m[4], (int)$m[5], 0, (int)$m[2], (int)$m[3], (int)$m[1]);
            return ($ts !== false && $ts > $now) ? $ts : null;
        }
        // تاریخ شمسی (YYYY/MM/DD HH:MM)
        if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})\s+(\d{1,2}):(\d{1,2})$/', $t, $m)) {
            $ts = Jalali::mktime((int)$m[4], (int)$m[5], 0, (int)$m[2], (int)$m[3], (int)$m[1]);
            return $ts > $now ? $ts : null;
        }
        return null;
    }
}
