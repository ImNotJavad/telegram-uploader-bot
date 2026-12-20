<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Upload;

use Uploderbot\Core\Context;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Core\UserState;
use Uploderbot\Modules\Admin\PanelService;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Modules\Media\MediaRepository;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\MediaDetect;
use Uploderbot\Shared\TextHelper;

/**
 * کنترلر آپلود تکی و آپلود فوری ادمین (دوزبانه FA + EN)
 */
final class SingleUploadController
{
    public function __construct(
        private readonly MediaRepository $media,
        private readonly TelegramAPI $api,
        private readonly UploadService $upload,
        private readonly PanelService $panel,
    ) {}

    public function uploadStart(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ctx->setStep('uplode');
        $this->api->sendText(Lang::t('upload_start_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function uploadMedia(Context $ctx): void
    {
        $lang = $ctx->lang();
        $media = MediaDetect::detect($ctx->message());
        if ($media === null) {
            $this->api->sendText(Lang::t('upload_invalid_media', $lang), PanelView::back($lang), null, $ctx->chatId());
            return;
        }
        if ($this->media->byFileId($media['file_id']) !== null) {
            $this->api->sendText(Lang::t('upload_dup_file_id', $lang), null, null, $ctx->chatId());
            return;
        }
        $media['orig_caption'] = (string)($ctx->message()->caption ?? '');
        $ctx->setState('uplode1', $media);
        $this->api->sendText(
            Lang::t('upload_caption_ask', $lang, [
                'TYPE' => TextHelper::typeLabel($media['type'], $lang),
                'SIZE' => TextHelper::humanSize($media['size']),
            ]),
            PanelView::back($lang),
            null,
            $ctx->chatId()
        );
    }

    public function uploadCaption(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = $ctx->text();
        if ($text === '' || $ctx->message() === null) {
            return;
        }
        if (mb_strlen($text) > 500) {
            $this->api->sendText(Lang::t('upload_caption_long', $lang), null, null, $ctx->chatId());
            return;
        }
        $saved = UserState::parseSingleUpload($ctx->save());
        if ($saved['file_id'] === '') {
            $this->panel->home($ctx);
            return;
        }
        $caption = ($text === '/post' || $text === '/default')
            ? $this->upload->resolveCaption((string)($saved['orig_caption'] ?? ''))
            : $this->upload->resolveCaption($text);
        $dupCode = $this->upload->findDuplicateCode($saved);
        $code = $this->upload->nextCode();
        $this->upload->storeItem($ctx, $code, $saved, $caption);

        $this->panel->home($ctx);
        $msg = UploadView::uploadDoneText($code, $saved['type'], $ctx->date, $saved['size'], $this->upload->dlLink($code, false), $lang);
        if ($dupCode !== null) {
            $msg .= Lang::t('upload_dup_note', $lang, ['CODE' => $dupCode]);
        }
        $this->api->sendText($msg, UploadView::uploadDoneKeyboard($code, $lang), null, $ctx->chatId());
    }

    public function instantAdminUpload(Context $ctx): void
    {
        $lang = $ctx->lang();
        $media = MediaDetect::detect($ctx->message());
        if ($media === null) {
            return;
        }
        $existingById = $this->media->byFileId($media['file_id']);
        if ($existingById !== null) {
            $existCode = (string)$existingById['code'];
            $existLink = $this->upload->dlLink($existCode);
            $this->api->sendText(
                Lang::t('instant_already_exists', $lang, ['CODE' => $existCode, 'LINK' => $existLink]),
                null,
                null,
                $ctx->chatId()
            );
            return;
        }
        $dupCode = $this->upload->findDuplicateCode($media);
        $code = $this->upload->nextCode();
        $caption = $this->upload->resolveCaption((string)($ctx->message()->caption ?? ''));
        $this->upload->storeItem($ctx, $code, $media, $caption);
        $link = $this->upload->dlLink($code);
        $dupNote = $dupCode !== null ? Lang::t('upload_dup_short', $lang, ['CODE' => $dupCode]) : '';
        $inline = Keyboard::inline([
            [
                ['text' => Lang::t('btn_set_password', $lang), 'callback_data' => 'password|' . $code],
                ['text' => Lang::t('btn_inline_set_thumb', $lang), 'callback_data' => 'thumb|' . $code],
            ],
            [
                ['text' => Lang::t('btn_send_channel_alt', $lang), 'callback_data' => 'send|' . $code],
                ['text' => Lang::t('btn_adv_send', $lang), 'callback_data' => 'advsend|' . $code],
            ],
        ]);
        $this->api->sendText(
            Lang::t('instant_done', $lang, ['CODE' => $code, 'LINK' => $link, 'DUP' => $dupNote]),
            $inline,
            null,
            $ctx->chatId()
        );
    }
}
