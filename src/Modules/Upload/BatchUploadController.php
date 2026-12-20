<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Upload;

use Uploderbot\Core\Config;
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
 * کنترلر آپلود گروهی (آلبوم/بسته چندفایلی) و آپلود دسته‌جمعی (دوزبانه FA + EN)
 */
final class BatchUploadController
{
    public function __construct(
        private readonly MediaRepository $media,
        private readonly Config $config,
        private readonly TelegramAPI $api,
        private readonly UploadService $upload,
        private readonly PanelService $panel,
    ) {}

    public function groupStart(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ctx->setStep('uplodegroup');
        $this->api->sendText(Lang::t('group_caption_ask', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function groupCaption(Context $ctx): void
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
        $caption = $this->upload->resolveCaption($text);
        $ctx->setState('getgroup', ['code' => '', 'caption' => $caption]);
        $this->api->sendText(
            Lang::t('group_send_media', $lang),
            Keyboard::reply([[['text' => Lang::t('btn_finish_upload', $lang)]], Keyboard::backRow($lang)]),
            null,
            $ctx->chatId()
        );
    }

    public function groupFinish(Context $ctx): void
    {
        if ($ctx->step() !== 'getgroup') {
            return;
        }
        $lang = $ctx->lang();
        $saved = UserState::parseGroupUpload($ctx->save());
        $code = $saved['code'];
        $count = $code !== '' ? $this->media->countByCode($code) : 0;
        if ($count < 2) {
            if ($code !== '' && $count > 0) {
                $this->media->deleteByCode($code);
            }
            $this->api->sendText(Lang::t('group_min_two', $lang), $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId());
            $ctx->clearStep();
            return;
        }
        $this->panel->home($ctx);
        $this->api->sendText(
            UploadView::groupDoneText($code, $count, $ctx->date, $this->upload->dlLink($code, false), $lang),
            UploadView::groupDoneKeyboard($code, $lang),
            null,
            $ctx->chatId()
        );
    }

    public function groupMedia(Context $ctx): void
    {
        $lang = $ctx->lang();
        $media = MediaDetect::detect($ctx->message());
        if ($media === null) {
            $this->api->sendText(Lang::t('group_invalid_media', $lang), null, null, $ctx->chatId());
            return;
        }
        if ($this->media->byFileId($media['file_id']) !== null) {
            $this->api->sendText(Lang::t('group_dup_media', $lang), null, null, $ctx->chatId());
            return;
        }
        $saved = UserState::parseGroupUpload($ctx->save());
        $code = $saved['code'] !== '' ? $saved['code'] : $this->upload->nextCode();
        $caption = $saved['caption'];
        $maxBundle = (int)$this->config->get('max_bundle_files', 20);
        if ($this->media->countByCode($code) >= $maxBundle) {
            $this->api->sendText(Lang::t('bundle_max_files', $lang, ['MAX' => $maxBundle]), null, null, $ctx->chatId());
            return;
        }
        $ctx->setStatePayload(['code' => $code, 'caption' => $caption]);
        $this->upload->storeItem($ctx, $code, $media, $caption);
        $this->api->sendText(
            Lang::t('group_item_saved', $lang, ['TYPE' => TextHelper::typeLabel($media['type'], $lang)]),
            null,
            null,
            $ctx->chatId()
        );
    }

    public function bulkStart(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ctx->setState('bulkuplode', ['links' => []]);
        $this->api->sendText(Lang::t('bulk_started', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function bulkReceive(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = trim($ctx->text());
        $data = $ctx->stateData();
        $links = is_array($data['links'] ?? null) ? $data['links'] : [];

        if ($text === '/done') {
            $this->panel->home($ctx);
            $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
            if ($links === []) {
                $this->api->sendText(Lang::t('bulk_empty', $lang), $kb, null, $ctx->chatId());
                return;
            }
            $total = count($links);
            $chunks = array_chunk($links, 30);
            $lastIdx = count($chunks) - 1;
            $num = 1;
            foreach ($chunks as $idx => $chunk) {
                $lines = [];
                foreach ($chunk as $link) {
                    $lines[] = "{$num}. {$link}";
                    $num++;
                }
                $header = $idx === 0
                    ? Lang::t('bulk_done_header', $lang, ['COUNT' => $total])
                    : Lang::t('bulk_more_header', $lang);
                $this->api->sendText($header . implode("\n", $lines), $idx === $lastIdx ? $kb : null, null, $ctx->chatId());
            }
            return;
        }

        $media = MediaDetect::detect($ctx->message());
        if ($media === null) {
            $this->api->sendText(Lang::t('bulk_invalid_media', $lang), PanelView::back($lang), null, $ctx->chatId());
            return;
        }
        $existingById = $this->media->byFileId($media['file_id']);
        if ($existingById !== null) {
            $existCode = (string)$existingById['code'];
            $this->api->sendText(
                Lang::t('bulk_dup_file', $lang, ['CODE' => $existCode]),
                PanelView::back($lang),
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
        $links[] = $link;
        $ctx->setState('bulkuplode', ['links' => $links]);

        $count = count($links);
        $dupNote = $dupCode !== null ? Lang::t('bulk_dup_tag', $lang, ['CODE' => $dupCode]) : '';
        $this->api->sendText(
            Lang::t('bulk_item_saved', $lang, ['NUM' => $count, 'CODE' => $code, 'LINK' => $link, 'DUP' => $dupNote]),
            PanelView::back($lang),
            null,
            $ctx->chatId()
        );
    }
}
