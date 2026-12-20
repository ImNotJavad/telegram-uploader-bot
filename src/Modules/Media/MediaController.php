<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Media;

use Uploderbot\Core\App;
use Uploderbot\Core\Cache;
use Uploderbot\Core\Context;
use Uploderbot\Core\Logger;
use Uploderbot\Core\PluginManager;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\LogGroupService;
use Uploderbot\Modules\Admin\PanelService;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Modules\Upload\UploadService;
use Uploderbot\Shared\Lang;

/**
 * مدیریت رسانه‌ها: حذف، اطلاعات، لیست، اسلاگ، کپشن، انقضا، پسورد و محدودیت دانلود (دوزبانه FA + EN)
 */
final class MediaController
{
    public function __construct(
        private readonly App $app,
        private readonly MediaRepository $media,
        private readonly Cache $cache,
        private readonly PluginManager $plugins,
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
        private readonly UploadService $upload,
        private readonly LogGroupService $logGroup,
        private readonly ?Logger $logger = null,
    ) {}

    public function deleteMenu(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->sendText(Lang::t('media_del_menu', $lang), MediaView::deleteChoice($lang), null, $ctx->chatId());
    }

    public function deleteSingleAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $this->api->deleteMessage($ctx->messageId(), $ctx->chatId());
        $ctx->setStep('delfile');
        $this->api->sendText(Lang::t('media_enter_code', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function deleteAllAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $key = PanelView::confirmInline('nos', 'delsure', $lang);
        $this->api->editText($ctx->messageId(), Lang::t('media_del_all_confirm', $lang), $key, $ctx->chatId());
    }

    public function deleteAllYes(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId(), Lang::t('ok_deleted', $lang));
        $this->media->deleteAll();
        $this->cache->deleteByPrefix('top_msg:');
        $this->plugins->fire('media.deleted', ['app' => $this->app, 'ctx' => $ctx, 'code' => '*']);
        $this->logGroup->logDelete($ctx->fromId(), '*', $lang);
        $this->api->editText($ctx->messageId(), Lang::t('media_del_all_done', $lang), null, $ctx->chatId());
    }

    public function cancelConfirm(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId(), Lang::t('ok_cancelled', $lang));
        $ctx->setStep(null);
        $this->api->editText($ctx->messageId(), Lang::t('cancelled_msg', $lang), null, $ctx->chatId());
    }

    public function deleteByCode(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = trim($ctx->text());
        $safeCode = htmlspecialchars($code, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        if ($this->performDelete($ctx, $code)) {
            $this->panel->home($ctx);
            $this->api->sendText(Lang::t('media_del_code_ok', $lang, ['CODE' => $safeCode]), $kb, null, $ctx->chatId());
            return;
        }
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('media_not_found_code', $lang), $kb, null, $ctx->chatId());
    }

    public function delCommand(Context $ctx): void
    {
        $lang = $ctx->lang();
        $parts = preg_split('/\s+/', trim($ctx->text()), 2) ?: [];
        $code = trim((string)($parts[1] ?? ''));
        if ($code === '') {
            $this->api->sendText(Lang::t('media_del_cmd_usage', $lang), null, null, $ctx->chatId());
            return;
        }
        $safeCode = htmlspecialchars($code, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!$this->performDelete($ctx, $code)) {
            $this->api->sendText(Lang::t('media_del_cmd_notfound', $lang, ['CODE' => $safeCode]), null, null, $ctx->chatId());
            return;
        }
        $this->api->sendText(Lang::t('media_del_cmd_ok', $lang, ['CODE' => $safeCode]), null, null, $ctx->chatId());
    }

    private function performDelete(Context $ctx, string $code): bool
    {
        if ($code === '' || $this->media->countByCode($code) === 0) {
            return false;
        }
        $storage = $this->logGroup->storageChannelId();
        if ($storage !== '') {
            foreach ($this->media->byCode($code) as $item) {
                $mid = (int)($item['storage_msg_id'] ?? 0);
                if ($mid > 0) {
                    try {
                        $this->api->deleteMessage($mid, $storage);
                    } catch (\Throwable $e) {
                        $this->logger?->warnThrottled('storage_delete', "media: حذف پیام ذخیره ({$code}#{$mid}) ناموفق بود: " . $e->getMessage(), 30);
                    }
                }
            }
        }
        $this->media->deleteByCode($code);
        $this->cache->deleteByPrefix('top_msg:');
        $this->plugins->fire('media.deleted', ['app' => $this->app, 'ctx' => $ctx, 'code' => $code]);
        $this->logGroup->logDelete($ctx->fromId(), $code, $ctx->lang());
        return true;
    }

    public function infoAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ctx->setStep('info');
        $this->api->sendText(Lang::t('media_enter_code', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function infoShow(Context $ctx): void
    {
        $lang = $ctx->lang();
        $file = $this->media->firstByCode($ctx->text());
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        if ($file === null) {
            $this->panel->home($ctx);
            $this->api->sendText(Lang::t('media_not_found_code', $lang), $kb, null, $ctx->chatId());
            return;
        }
        $code = (string)$file['code'];
        $count = $this->media->countByCode($code);
        $hasPass = (string)($file['password'] ?? '') !== '';
        $this->panel->home($ctx);
        $this->api->sendText(
            MediaView::mediaInfoText($code, $count, $file, $this->upload->dlLink($code, false), $lang),
            MediaView::mediaInfoKeyboard($code, $hasPass, $lang),
            null,
            $ctx->chatId()
        );
    }

    public function setSlugAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = $ctx->cbSuffix('setslug|');
        if ($code === '' || $this->media->countByCode($code) === 0) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('like_not_found', $lang), true);
            return;
        }
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('setslug|' . $code);
        $this->api->sendText(Lang::t('slug_ask', $lang, ['CODE' => $code]), PanelView::back($lang), null, $ctx->chatId());
    }

    public function setSlugSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $raw = trim($ctx->text());
        $code = explode('|', $ctx->step())[1] ?? '';
        $kb = $this->panel->homeKeyboard($ctx->isOwner, $lang);
        if ($code === '' || $this->media->countByCode($code) === 0) {
            $this->panel->home($ctx);
            return;
        }
        if ($raw === '/clear') {
            $this->media->setSlug($code, null);
            $this->panel->home($ctx);
            $this->api->sendText(Lang::t('slug_cleared', $lang, ['CODE' => $code]), $kb, null, $ctx->chatId());
            return;
        }
        if (preg_match('/^[A-Za-z0-9_-]{3,32}$/', $raw) !== 1 || str_starts_with($raw, 'dl_') || str_starts_with($raw, 'get_')) {
            $this->api->sendText(Lang::t('slug_invalid', $lang), null, null, $ctx->chatId());
            return;
        }
        if ($this->media->slugExists($raw, $code)) {
            $this->api->sendText(Lang::t('slug_exists', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->media->setSlug($code, $raw);
        $this->panel->home($ctx);
        $this->api->sendText(
            Lang::t('slug_saved', $lang, ['CODE' => $code, 'LINK' => $this->upload->dlLink($raw, false)]),
            $kb,
            null,
            $ctx->chatId()
        );
    }

    public function editCaptionAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = $ctx->cbSuffix('editcap|');
        if ($code === '' || $this->media->countByCode($code) === 0) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('like_not_found', $lang), true);
            return;
        }
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('editcap|' . $code);
        $this->api->sendText(Lang::t('editcap_ask', $lang, ['CODE' => $code]), PanelView::back($lang), null, $ctx->chatId());
    }

    public function editCaptionSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = $ctx->text();
        if ($text === '') {
            return;
        }
        if (mb_strlen($text) > 500) {
            $this->api->sendText(Lang::t('upload_caption_long', $lang), null, null, $ctx->chatId());
            return;
        }
        $code = explode('|', $ctx->step())[1] ?? '';
        if ($code === '' || $this->media->countByCode($code) === 0) {
            $this->panel->home($ctx);
            return;
        }
        $this->media->updateByCode($code, ['caption' => $this->upload->resolveCaption($text)]);
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('editcap_saved', $lang, ['CODE' => $code]), $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId());
    }

    public function setExpiryAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = substr($ctx->data(), 7);
        if ($code === '' || $this->media->countByCode($code) === 0) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('like_not_found', $lang), true);
            return;
        }
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('setexp|' . $code);
        $this->api->sendText(Lang::t('expiry_ask', $lang, ['CODE' => $code]), PanelView::back($lang), null, $ctx->chatId());
    }

    public function setExpirySave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = $ctx->text();
        if (!ctype_digit($text) || (int)$text > 87600) {
            $this->api->sendText(Lang::t('expiry_invalid', $lang), null, null, $ctx->chatId());
            return;
        }
        $code = explode('|', $ctx->step())[1] ?? '';
        if ($code === '' || $this->media->countByCode($code) === 0) {
            $this->panel->home($ctx);
            return;
        }
        $hours = (int)$text;
        $this->media->updateByCode($code, ['expires_at' => $hours > 0 ? time() + ($hours * 3600) : null]);
        $this->panel->home($ctx);
        $shown = $hours === 0 ? Lang::t('expiry_none', $lang) : Lang::t('expiry_hours', $lang, ['H' => $hours]);
        $this->api->sendText(
            Lang::t('expiry_saved', $lang, ['CODE' => $code, 'SHOWN' => $shown]),
            $this->panel->homeKeyboard($ctx->isOwner, $lang),
            null,
            $ctx->chatId()
        );
    }

    public function listMedia(Context $ctx): void
    {
        $lang = $ctx->lang();
        $rows = $this->media->latestBundles(10);
        if ($rows === []) {
            $this->api->sendText(Lang::t('media_list_empty', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->api->sendText(MediaView::mediaListText($rows, $lang), null, null, $ctx->chatId());
    }

    public function passwordAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ctx->setStep('setpass');
        $this->api->sendText(Lang::t('media_enter_code', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function passwordCode(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = $ctx->text();
        if ($this->media->countByCode($code) > 0) {
            $ctx->setStep('setpass2', $code);
            $this->api->sendText(Lang::t('pass_ask_step', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('media_not_found_code', $lang), $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId());
    }

    public function passwordSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = $ctx->text();
        if ($text === '') {
            return;
        }
        if (mb_strlen($text) > 10) {
            $this->api->sendText(Lang::t('pass_too_long', $lang), null, null, $ctx->chatId());
            return;
        }
        $code = $ctx->save();
        if ($this->media->countByCode($code) > 0) {
            $this->media->updateByCode($code, ['password' => password_hash($text, PASSWORD_DEFAULT)]);
        }
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('pass_saved_media', $lang, ['CODE' => $code]), $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId());
    }

    public function maxdlAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ctx->setStep('maxdl');
        $this->api->sendText(Lang::t('maxdl_ask_code', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function maxdlCode(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = $ctx->text();
        if ($this->media->countByCode($code) > 0) {
            $ctx->setStep('maxdl2', $code);
            $this->api->sendText(Lang::t('maxdl_ask_val', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->panel->home($ctx);
        $this->api->sendText(Lang::t('media_not_found_code', $lang), $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId());
    }

    public function maxdlSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $text = $ctx->text();
        if (!ctype_digit($text)) {
            $this->api->sendText(Lang::t('err_latin_digits', $lang), null, null, $ctx->chatId());
            return;
        }
        $code = $ctx->save();
        if ($this->media->countByCode($code) > 0) {
            $this->media->updateByCode($code, ['max_dl' => (int)$text]);
        }
        $this->panel->home($ctx);
        $shown = (int)$text === 0 ? Lang::t('maxdl_unlimited', $lang) : Lang::t('maxdl_downloads', $lang, ['N' => $text]);
        $this->api->sendText(
            Lang::t('maxdl_saved', $lang, ['CODE' => $code, 'SHOWN' => $shown]),
            $this->panel->homeKeyboard($ctx->isOwner, $lang),
            null,
            $ctx->chatId()
        );
    }
}
