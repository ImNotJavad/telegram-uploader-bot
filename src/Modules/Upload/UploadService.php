<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Upload;

use Uploderbot\Core\App;
use Uploderbot\Core\Cache;
use Uploderbot\Core\Config;
use Uploderbot\Core\Context;
use Uploderbot\Core\Database;
use Uploderbot\Core\Logger;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Core\PluginManager;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Modules\Admin\LogGroupService;
use Uploderbot\Modules\Media\MediaRepository;
use Uploderbot\Shared\Bidi;
use Uploderbot\Shared\CodeGen;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\Link;
use Uploderbot\Shared\TextHelper;

/**
 * سرویس مدیریت آپلود تکی/گروهی و انتشار در چنل رسانه (با پشتیبانی آلبوم‌های چندتایی بالای ۱۰ فایل)
 */
final class UploadService
{
    public function __construct(
        private readonly App $app,
        private readonly Database $db,
        private readonly MediaRepository $media,
        private readonly Settings $settings,
        private readonly Cache $cache,
        private readonly Config $config,
        private readonly PluginManager $plugins,
        private readonly TelegramAPI $api,
        private readonly LogGroupService $logGroup,
        private readonly ?Logger $logger = null,
    ) {}

    public function nextCode(): string
    {
        return CodeGen::random($this->db, (int)$this->config->get('code_length', 6));
    }

    public function resolveCaption(string $text): ?string
    {
        if ($text === '/skip') {
            return null;
        }
        if ($text === '/text') {
            $def = (string)$this->settings->get('caption', '');
            return $def !== '' ? $def : null;
        }
        if ($this->settings->flag('caption_clean')) {
            $text = self::cleanCaptionText($text);
        }
        return $text !== '' ? $text : null;
    }

    public static function cleanCaptionText(string $caption): string
    {
        $clean = preg_replace('/@[A-Za-z0-9_]{3,}/u', '', $caption) ?? $caption;
        $clean = preg_replace('#https?://\S+|(?:t\.me|telegram\.me)/\S+#iu', '', $clean) ?? $clean;
        $clean = preg_replace("/[ \t]{2,}/", ' ', $clean) ?? $clean;
        $clean = preg_replace("/\n{3,}/", "\n\n", $clean) ?? $clean;
        return trim($clean);
    }

    /** @param array<string, mixed> $mediaData */
    public function findDuplicateCode(array $mediaData): ?string
    {
        $uniq = (string)($mediaData['file_unique_id'] ?? '');
        if ($uniq === '') {
            return null;
        }
        $existing = $this->media->findByUniqueId($uniq);
        return $existing !== null ? (string)($existing['code'] ?? '') : null;
    }

    /** @param array{file_id: string, file_unique_id?: string, type: string, size: int} $mediaData */
    public function storeItem(Context $ctx, string $code, array $mediaData, ?string $caption): void
    {
        $this->media->create([
            'code'           => $code,
            'file_id'        => (string)$mediaData['file_id'],
            'file_unique_id' => (string)($mediaData['file_unique_id'] ?? ''),
            'type'           => (string)$mediaData['type'],
            'size'           => TextHelper::humanSize((int)$mediaData['size']),
            'caption'        => $caption,
            'created'        => $ctx->date,
            'max_dl'         => 0,
            'downloads'      => 0,
            'likes'          => 0,
            'dislikes'       => 0,
        ]);
        if ($this->settings->flag('top_active')) {
            $this->cache->deleteByPrefix('top_msg:');
        }
        $this->plugins->fire('media.uploaded', [
            'app' => $this->app, 'ctx' => $ctx, 'code' => $code, 'file_id' => (string)$mediaData['file_id'],
        ]);

        $lang = $ctx->lang();
        $typeLabel = TextHelper::typeLabel((string)$mediaData['type'], $lang);
        $storage = $this->logGroup->storageChannelId();
        if ($storage !== '') {
            try {
                $res = $this->api->sendMedia((string)$mediaData['type'], $storage, (string)$mediaData['file_id'], [
                    'caption'    => Lang::t('storage_backup_cap', $lang, [
                        'CODE' => $code,
                        'UID'  => $ctx->fromId(),
                        'TYPE' => $typeLabel,
                    ]),
                    'parse_mode' => 'HTML',
                ]);
                if ($res && !empty($res->ok) && isset($res->result->message_id)) {
                    $this->media->setStorageMsgId($code, (string)$mediaData['file_id'], (int)$res->result->message_id);
                }
            } catch (\Throwable $e) {
                $this->logger?->warnThrottled('storage_forward', "upload: ارسال بکاپ به کانال ذخیره ناموفق بود ({$code}): " . $e->getMessage(), 30);
            }
        }
        $this->logGroup->logUpload($ctx->fromId(), $code, $typeLabel, 1, $lang);
    }

    public function dlLink(string $code, ?bool $short = null): string
    {
        return Link::dlFor($this->api, $this->settings, $this->cache, $this->config, $code, $short);
    }

    /** @param list<array{text: string, url: string}> $extraButtons */
    public function postToMediaChannel(string $code, array $extraButtons = [], int $autoDeleteSeconds = 0, string $lang = 'fa'): void
    {
        $files = $this->media->byCode($code);
        if ($files === []) {
            return;
        }
        $canonCode = (string)$files[0]['code'];
        $rawBtn = trim((string)$this->settings->get('getfile', ''));
        $stockFaBtn = trim((string)(((array)$this->config->get('default_texts', []))['getfile'] ?? '😍 دریافت فایل 😍'));
        $buttonText = ($rawBtn === '' || ($lang === 'en' && $rawBtn === $stockFaBtn))
            ? Lang::t('default_getfile', $lang)
            : $rawBtn;
        $link = $this->dlLink($canonCode, false);
        $rows = [[['text' => $buttonText, 'url' => $link]]];
        foreach ($extraButtons as $btn) {
            if (!empty($btn['text']) && !empty($btn['url'])) {
                $rows[] = [['text' => (string)$btn['text'], 'url' => (string)$btn['url']]];
            }
        }
        $key = Keyboard::inline($rows);
        $channel = (string)$this->settings->get('media_channel', '');
        if ($channel === '') {
            return;
        }

        $downloads = (string)($files[0]['downloads'] ?? 0);
        $rawCap = str_replace('{DOWNLOADS}', $downloads, (string)($files[0]['caption'] ?? ''));
        $count = count($files);
        $suffix = "\n\n🔗 {$link}" . ($count > 1 ? Lang::t('channel_bundle_count', $lang, ['COUNT' => $count]) : '');
        if ($rawCap === '') {
            $caption = Lang::t('channel_new_media', $lang) . $suffix;
        } else {
            // محاسبه سقف ۱۰۲۴ کاراکتر با احتساب نشانگرهای نامرئی Bidi تا لینک دانلود در انتها هرگز بریده نشود
            $formattedSuffixLen = mb_strlen(Bidi::formatHtml($suffix, $lang), 'UTF-8');
            $maxBody = max(0, 1024 - $formattedSuffixLen);
            if (mb_strlen(Bidi::formatHtml($rawCap . $suffix, $lang), 'UTF-8') > 1024) {
                $plain = strip_tags($rawCap);
                $cap = $maxBody > 1 ? mb_substr($plain, 0, $maxBody - 1, 'UTF-8') . '…' : '';
                while ($cap !== '' && mb_strlen(Bidi::formatHtml($cap . $suffix, $lang), 'UTF-8') > 1024) {
                    $excess = mb_strlen(Bidi::formatHtml($cap . $suffix, $lang), 'UTF-8') - 1024;
                    $nextLen = max(0, mb_strlen($cap, 'UTF-8') - $excess - 1);
                    $cap = $nextLen > 0 ? mb_substr($plain, 0, $nextLen, 'UTF-8') . '…' : '';
                }
                $rawCap = $cap;
            }
            $caption = $rawCap . $suffix;
        }

        $postedIds = [];
        $types = array_column($files, 'type');
        $this->api->withLang($lang, function () use ($count, $types, $files, $caption, $channel, $key, $downloads, &$postedIds): void {
            if ($count > 1 && !array_diff($types, ['photo', 'video'])) {
                $chunks = array_chunk($files, 10);
                $lastIdx = count($chunks) - 1;
                foreach ($chunks as $chunkIdx => $chunk) {
                    if (count($chunk) >= 2) {
                        $media = [];
                        foreach ($chunk as $idx => $f) {
                            $item = ['type' => (string)$f['type'], 'media' => (string)$f['file_id']];
                            if ($chunkIdx === 0 && $idx === 0) {
                                $item['caption'] = $caption;
                                $item['parse_mode'] = 'HTML';
                            }
                            $media[] = $item;
                        }
                        $res = $this->api->sendAlbum($channel, $media);
                        if ($res && !empty($res->ok) && is_array($res->result)) {
                            foreach ($res->result as $m) {
                                if (isset($m->message_id)) {
                                    $postedIds[] = (int)$m->message_id;
                                }
                            }
                        }
                    } else {
                        $f = $chunk[0];
                        $res = $this->api->sendMedia((string)$f['type'], $channel, (string)$f['file_id'], [
                            'caption'      => $chunkIdx === 0 || $chunkIdx === $lastIdx ? $caption : '',
                            'parse_mode'   => 'HTML',
                            'reply_markup' => $chunkIdx === $lastIdx ? $key : null,
                        ]);
                        if ($res && !empty($res->ok) && isset($res->result->message_id)) {
                            $postedIds[] = (int)$res->result->message_id;
                        }
                    }
                }
            } else {
                $last = $count - 1;
                foreach ($files as $i => $f) {
                    $res = $this->api->sendMedia((string)$f['type'], $channel, (string)$f['file_id'], [
                        'caption'      => $i === $last ? $caption : str_replace('{DOWNLOADS}', $downloads, (string)($f['caption'] ?? '')),
                        'parse_mode'   => 'HTML',
                        'reply_markup' => $i === $last ? $key : null,
                    ]);
                    if ($res && !empty($res->ok) && isset($res->result->message_id)) {
                        $postedIds[] = (int)$res->result->message_id;
                    }
                }
            }
        });

        if ($autoDeleteSeconds > 0 && $postedIds !== []) {
            $due = time() + $autoDeleteSeconds;
            $jobs = $this->app->jobs();
            foreach ($postedIds as $mid) {
                $jobs->enqueue(\Uploderbot\Core\JobQueue::TYPE_DELETE_MSG, [
                    'chat_id'    => $channel,
                    'message_id' => $mid,
                ], $due);
            }
        }
    }
}
