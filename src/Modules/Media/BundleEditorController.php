<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Media;

use Uploderbot\Core\Config;
use Uploderbot\Core\Context;
use Uploderbot\Core\JobQueue;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\FeatureService;
use Uploderbot\Modules\Admin\PanelService;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Modules\Upload\ScheduledChannelPostJob;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\MediaDetect;
use Uploderbot\Shared\TextHelper;

/**
 * ویرایشگر آیتم‌ها و تگ‌های بسته رسانه + زمان‌بندی ساده چنل (دوزبانه FA + EN)
 */
final class BundleEditorController
{
    public function __construct(
        private readonly TelegramAPI $api,
        private readonly PanelService $panel,
        private readonly FeatureService $features,
        private readonly MediaRepository $media,
        private readonly JobQueue $jobs,
        private readonly Config $config,
    ) {}

    public function editBundleAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ctx->setStep('edit_bundle_code');
        $this->api->sendText(Lang::t('bedit_ask_code', $lang), PanelView::back($lang), null, $ctx->chatId());
    }

    public function editBundleShow(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = $this->extractCode($ctx->text());
        if ($this->media->findBundle($code) === null) {
            $this->api->sendText(Lang::t('bedit_not_found', $lang), null, null, $ctx->chatId());
            return;
        }
        $ctx->clearStep();
        $this->renderBundleEditor($ctx->chatId(), $code, 0, $lang);
    }

    public function bundleItemAction(Context $ctx): void
    {
        $lang = $ctx->lang();
        $parts = explode('|', $ctx->data());
        $action = $parts[0] ?? '';
        $code = $parts[1] ?? '';
        $itemId = (int)($parts[2] ?? 0);
        $bundle = $this->media->findBundle($code);
        if ($bundle === null || $itemId <= 0) {
            $this->api->answerCallback($ctx->callbackId(), Lang::t('err_not_found', $lang), true);
            return;
        }

        $items = $this->media->listItems((int)$bundle['id']);
        if ($action === 'bitem_del') {
            if (count($items) <= 1) {
                $this->api->answerCallback($ctx->callbackId(), Lang::t('bedit_min_one', $lang), true);
                return;
            }
            $this->media->deleteItem((int)$bundle['id'], $itemId);
            $this->features->logAdmin($ctx->fromId(), 'bundle_item_del', "{$code}#{$itemId}");
            $this->api->answerCallback($ctx->callbackId(), Lang::t('bedit_item_deleted', $lang));
        } elseif ($action === 'bitem_up' || $action === 'bitem_down') {
            $ids = array_map(static fn (array $it): int => (int)$it['id'], $items);
            $idx = array_search($itemId, $ids, true);
            $swapIdx = is_int($idx) ? ($action === 'bitem_up' ? $idx - 1 : $idx + 1) : -1;
            if (is_int($idx) && isset($ids[$swapIdx])) {
                [$ids[$idx], $ids[$swapIdx]] = [$ids[$swapIdx], $ids[$idx]];
                $this->media->reorderItems($ids);
                $this->api->answerCallback($ctx->callbackId(), Lang::t('bedit_item_moved', $lang));
            } else {
                $this->api->answerCallback($ctx->callbackId());
                return;
            }
        }
        $this->renderBundleEditor($ctx->chatId(), $code, $ctx->messageId(), $lang);
    }

    public function bundleItemAddAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = substr($ctx->data(), 10);
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('bitem_add_file', $code);
        $this->api->sendText(Lang::t('bedit_add_ask', $lang, ['CODE' => $code]), PanelView::back($lang), null, $ctx->chatId(), 'HTML');
    }

    public function bundleItemAddSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = (string)$ctx->save();
        $bundle = $this->media->findBundle($code);
        if ($bundle === null) {
            $this->panel->home($ctx);
            return;
        }
        $detected = MediaDetect::detect($ctx->message());
        if ($detected === null) {
            $this->api->sendText(Lang::t('bedit_add_invalid', $lang), null, null, $ctx->chatId());
            return;
        }
        if ($this->media->byFileId($detected['file_id']) !== null) {
            $this->api->sendText(Lang::t('bedit_add_dup', $lang), null, null, $ctx->chatId());
            return;
        }
        $maxBundle = (int)$this->config->get('max_bundle_files', 20);
        if ($this->media->countByCode($code) >= $maxBundle) {
            $this->api->sendText(Lang::t('bundle_max_files', $lang, ['MAX' => $maxBundle]), null, null, $ctx->chatId());
            return;
        }
        $this->media->appendItem((int)$bundle['id'], [
            'file_id'        => $detected['file_id'],
            'file_unique_id' => $detected['file_unique_id'] !== '' ? $detected['file_unique_id'] : null,
            'type'           => $detected['type'],
            'size'           => TextHelper::humanSize($detected['size']),
            'caption'        => (string)($ctx->message()->caption ?? ''),
        ]);
        $this->features->logAdmin($ctx->fromId(), 'bundle_item_add', $code);
        $ctx->clearStep();
        $this->api->sendText(Lang::t('bedit_add_ok', $lang), $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId());
        $this->renderBundleEditor($ctx->chatId(), $code, 0, $lang);
    }

    public function bundleTagAddAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = substr($ctx->data(), 9);
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('btag_add_name', $code);
        $this->api->sendText(Lang::t('bedit_tag_ask', $lang, ['CODE' => $code]), PanelView::back($lang), null, $ctx->chatId(), 'HTML');
    }

    public function bundleTagAddSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $code = (string)$ctx->save();
        $tag = trim($ctx->text());
        if ($this->media->findBundle($code) === null || $tag === '') {
            $this->panel->home($ctx);
            return;
        }
        if (strlen('tag|' . $tag) > 64) {
            $this->api->sendText(Lang::t('bedit_tag_too_long', $lang), null, null, $ctx->chatId());
            return;
        }
        $this->features->addTag($code, $tag);
        $this->features->logAdmin($ctx->fromId(), 'bundle_tag_add', "{$code}:{$tag}");
        $ctx->clearStep();
        $safeTag = htmlspecialchars($tag, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->api->sendText(Lang::t('bedit_tag_ok', $lang, ['TAG' => $safeTag]), $this->panel->homeKeyboard($ctx->isOwner, $lang), null, $ctx->chatId());
        $this->renderBundleEditor($ctx->chatId(), $code, 0, $lang);
    }

    public function schedChannelAsk(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $ctx->setStep('sched_ch_post');
        $this->api->sendText(Lang::t('bedit_sched_ask', $lang), PanelView::back($lang), null, $ctx->chatId(), 'HTML');
    }

    public function schedChannelSave(Context $ctx): void
    {
        $lang = $ctx->lang();
        $parts = preg_split('/\s+/', trim($ctx->text()));
        $code = $parts[0] ?? '';
        $mins = isset($parts[1]) && ctype_digit($parts[1]) ? (int)$parts[1] : 0;
        if ($code === '' || $mins <= 0 || $mins > 43200) {
            $this->api->sendText(Lang::t('bedit_sched_invalid', $lang), null, null, $ctx->chatId(), 'HTML');
            return;
        }
        if ($this->media->findBundle($code) === null) {
            $this->api->sendText(Lang::t('bedit_not_found', $lang), null, null, $ctx->chatId());
            return;
        }
        $runAt = time() + ($mins * 60);
        $this->jobs->enqueue(ScheduledChannelPostJob::TYPE, ['code' => $code, 'admin_id' => $ctx->fromId()], $runAt);
        $this->features->logAdmin($ctx->fromId(), 'sched_channel_post', "{$code} (+{$mins}m)");
        $this->panel->home($ctx);
        $this->api->sendText(
            Lang::t('bedit_sched_ok', $lang, ['CODE' => $code, 'MINS' => $mins]),
            $this->panel->homeKeyboard($ctx->isOwner, $lang),
            null,
            $ctx->chatId(),
            'HTML'
        );
    }

    public function cancelConfirm(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId(), Lang::t('ok_cancelled', $lang));
        $this->api->editText($ctx->messageId(), Lang::t('op_cancelled_msg', $lang), null, $ctx->chatId());
    }

    private function renderBundleEditor(int $chatId, string $code, int $messageId, string $lang): void
    {
        $bundle = $this->media->findBundle($code);
        if ($bundle === null) {
            return;
        }
        $items = $this->media->listItems((int)$bundle['id']);
        $tagList = array_map(
            static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $this->media->listTags($code)
        );
        $sep = $lang === 'en' ? ', ' : '، ';
        $tagStr = $tagList === [] ? Lang::t('none', $lang) : implode($sep, $tagList);
        $text = Lang::t('bedit_header', $lang, [
            'CODE'  => $code,
            'TAGS'  => $tagStr,
            'COUNT' => count($items),
        ]);
        $rows = [];
        foreach ($items as $i => $it) {
            $iid = (int)$it['id'];
            $typeLabel = TextHelper::typeLabel((string)$it['type'], $lang);
            $rows[] = [
                ['text' => '#' . ($i + 1) . " ({$typeLabel})", 'callback_data' => 'noop'],
                ['text' => '⬆️', 'callback_data' => "bitem_up|{$code}|{$iid}"],
                ['text' => '⬇️', 'callback_data' => "bitem_down|{$code}|{$iid}"],
                ['text' => '🗑', 'callback_data' => "bitem_del|{$code}|{$iid}"],
            ];
        }
        $rows[] = [
            ['text' => Lang::t('bedit_add_file_btn', $lang), 'callback_data' => "bitem_add|{$code}"],
            ['text' => Lang::t('bedit_add_tag_btn', $lang), 'callback_data' => "btag_add|{$code}"],
        ];
        if ($messageId > 0) {
            $this->api->editText($messageId, $text, Keyboard::inline($rows), $chatId);
        } else {
            $this->api->sendText($text, Keyboard::inline($rows), null, $chatId, 'HTML');
        }
    }

    private function extractCode(string $input): string
    {
        $input = trim($input);
        return preg_match('/(?:dl|get)_([A-Za-z0-9]+)/', $input, $m) ? $m[1] : $input;
    }
}
