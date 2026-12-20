<?php
declare(strict_types=1);

namespace Uploderbot\Modules\User;

use Uploderbot\Core\Cache;
use Uploderbot\Core\Config;
use Uploderbot\Core\Context;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\FeatureService;
use Uploderbot\Modules\Media\MediaRepository;
use Uploderbot\Shared\Bidi;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\Link;
use Uploderbot\Shared\TextHelper;

/**
 * کنترلر کشف محتوا: برترین‌ها، علاقه‌مندی‌ها، تاریخچه، تگ‌ها و جستجوی اینلاین
 */
final class DiscoveryController
{
    public const string TOP_BUTTON = '🌟 بیشترین دانلودی ها 🌟';

    public function __construct(
        private readonly MediaRepository $media,
        private readonly Settings $settings,
        private readonly Cache $cache,
        private readonly Config $config,
        private readonly TelegramAPI $api,
        private readonly FeatureService $features,
    ) {}

    public function inlineSearch(Context $ctx): void
    {
        $iqId = $ctx->update->inlineQueryId();
        if (!$ctx->isAdmin || !$this->settings->flag('inline_active')) {
            $this->api->answerInlineQuery($iqId, [], 5, true);
            return;
        }

        $pageSize = 20;
        $offset = max(0, (int)$ctx->update->inlineQueryOffset());
        $rows = $this->media->searchBundles($ctx->update->inlineQueryText(), $pageSize + 1, $offset);
        $nextOffset = '';
        if (count($rows) > $pageSize) {
            array_pop($rows);
            $nextOffset = (string)($offset + $pageSize);
        }
        $lang = $ctx->lang();
        $rawBtn = trim((string)$this->settings->get('getfile', ''));
        $stockFaBtn = trim((string)(((array)$this->config->get('default_texts', []))['getfile'] ?? '😍 دریافت فایل 😍'));
        $buttonText = ($rawBtn === '' || ($lang === 'en' && $rawBtn === $stockFaBtn))
            ? Lang::t('default_getfile', $lang)
            : $rawBtn;
        $results = [];

        foreach ($rows as $row) {
            $code = (string)$row['code'];
            $linkTarget = !empty($row['slug']) ? (string)$row['slug'] : $code;
            $link = Link::dlFor($this->api, $this->settings, $this->cache, $this->config, $linkTarget, false);
            $rawCap = trim((string)($row['caption'] ?? ''));
            $safeCap = $rawCap !== ''
                ? htmlspecialchars(mb_substr($rawCap, 0, 120), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                : TextHelper::typeLabel((string)($row['type'] ?? 'document'), $lang);
            $msgText = Bidi::formatHtml(
                Lang::t('inline_msg', $lang, [
                    'CAP'       => $safeCap,
                    'CODE'      => $code,
                    'DOWNLOADS' => (int)$row['downloads'],
                ]),
                $lang
            );
            $title = Bidi::formatPlain(
                Lang::t('inline_title', $lang, ['CODE' => $code, 'COUNT' => (int)$row['files']]),
                $lang
            );
            $desc = Bidi::formatPlain(
                $rawCap !== ''
                    ? mb_substr($rawCap, 0, 80)
                    : Lang::t('inline_desc_dl', $lang, ['DOWNLOADS' => (int)$row['downloads']]),
                $lang
            );

            $results[] = [
                'type'        => 'article',
                'id'          => $code,
                'title'       => $title,
                'description' => $desc,
                'input_message_content' => [
                    'message_text' => $msgText,
                    'parse_mode'   => 'HTML',
                ],
                'reply_markup' => [
                    'inline_keyboard' => [
                        [['text' => $buttonText, 'url' => $link]],
                    ],
                ],
            ];
        }

        $this->api->answerInlineQuery($iqId, $results, 5, true, $nextOffset);
    }

    public function top(Context $ctx): void
    {
        if (!$this->settings->flag('top_active')) {
            return;
        }
        $lang = $ctx->lang();
        $limit = max(1, $this->settings->int('top_limit', 20));
        $shortOn = $this->settings->flag('shortlink') ? '1' : '0';
        $cacheKey = $lang === 'fa'
            ? 'top_msg:' . $limit . ':' . $shortOn
            : 'top_msg:' . $lang . ':' . $limit . ':' . $shortOn;
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null && $cached !== '') {
            $this->api->sendText($cached, null, null, $ctx->chatId());
            return;
        }
        $rows = $this->media->top($limit);
        if ($rows === []) {
            $this->api->sendText(Lang::t('top_empty', $lang), null, null, $ctx->chatId());
            return;
        }
        $out = Lang::t('top_header', $lang);
        foreach ($rows as $i => $row) {
            $link = Link::dlFor($this->api, $this->settings, $this->cache, $this->config, (string)$row['code']);
            $out .= UserView::topItem($i, $link, (int)$row['downloads'], $lang);
        }
        $this->cache->set($cacheKey, $out, 300);
        $this->api->sendText($out, null, null, $ctx->chatId());
    }

    public function favorites(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->renderCodeList($ctx, $this->features->listFavorites($ctx->fromId()), 'fav_empty', 'fav_header', $lang);
    }

    public function favToggle(Context $ctx): void
    {
        $code = substr($ctx->data(), 4);
        $lang = $ctx->lang();
        $added = $this->features->toggleFavorite($ctx->fromId(), $code);
        $this->api->answerCallback($ctx->callbackId(), Lang::t($added ? 'fav_added' : 'fav_removed', $lang), false);
    }

    public function history(Context $ctx): void
    {
        $lang = $ctx->lang();
        $this->renderCodeList($ctx, $this->features->listHistory($ctx->fromId()), 'history_empty', 'history_header', $lang);
    }

    public function categories(Context $ctx): void
    {
        $lang = $ctx->lang();
        $tags = $this->features->allTags();
        if ($tags === []) {
            $this->api->sendText(Lang::t('tags_empty', $lang), null, null, $ctx->chatId());
            return;
        }
        $rows = [];
        foreach (array_chunk($tags, 2) as $pair) {
            $row = [];
            foreach ($pair as $tag) {
                $row[] = ['text' => "🏷 {$tag}", 'callback_data' => "tag|{$tag}"];
            }
            $rows[] = $row;
        }
        $this->api->sendText(Lang::t('tags_header', $lang), Keyboard::inline($rows), null, $ctx->chatId());
    }

    public function tagFilter(Context $ctx): void
    {
        $tag = substr($ctx->data(), 4);
        $lang = $ctx->lang();
        $this->api->answerCallback($ctx->callbackId());
        $items = $this->features->bundlesByTag($tag);
        if ($items === []) {
            $this->api->sendText(Lang::t('tag_results_empty', $lang), null, null, $ctx->chatId());
            return;
        }
        $bot = $this->api->botUsername();
        $safeTag = htmlspecialchars($tag, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = "🏷 <b>{$safeTag}</b>\n\n";
        foreach ($items as $i => $item) {
            $link = Link::download($bot, (string)$item['code']);
            $text .= ($i + 1) . ") 🔗 {$link} (📥 " . (int)$item['downloads'] . ")\n";
        }
        $this->api->sendText($text, null, null, $ctx->chatId(), 'HTML');
    }

    /** @param array<int, array<string, mixed>> $items */
    private function renderCodeList(Context $ctx, array $items, string $emptyKey, string $headerKey, string $lang): void
    {
        if ($items === []) {
            $this->api->sendText(Lang::t($emptyKey, $lang), null, null, $ctx->chatId());
            return;
        }
        $bot = $this->api->botUsername();
        $text = Lang::t($headerKey, $lang);
        foreach ($items as $i => $item) {
            $link = Link::download($bot, (string)$item['bundle_code']);
            $text .= ($i + 1) . ") 🔗 {$link}\n";
        }
        $this->api->sendText($text, null, null, $ctx->chatId(), 'HTML');
    }
}
