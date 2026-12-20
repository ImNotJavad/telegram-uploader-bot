<?php
declare(strict_types=1);

namespace Uploderbot\Core;

use Uploderbot\Shared\Bidi;
use Uploderbot\Shared\Enums\MediaType;
use Uploderbot\Shared\Channel;
use Uploderbot\Shared\Lang;

/**
 * کلاینت Telegram Bot API (بهینه‌شده برای PHP 8.4/8.5 و اجرای هم‌زمان curl_multi)
 */
class TelegramAPI
{
    public const int INVITE_TTL       = 21600;
    public const int BOT_USERNAME_TTL = 21600;
    public const int MAX_RETRY_AFTER  = 30;

    private ?string $username = null;
    private ?object $me = null;
    private ?\CurlHandle $curlHandle = null;
    private ?\CurlHandle $pollHandle = null;
    private string $directionLang = 'fa';

    public function setDirectionLang(string $lang): void
    {
        $this->directionLang = Lang::normalize($lang);
    }

    public function directionLang(): string
    {
        return $this->directionLang;
    }

    /**
     * اجرای موقت تماس‌های API با جهت‌دهی زبان مشخص (برای ارسال پیام به کاربر/ادمین دیگر)
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function withLang(string $lang, callable $fn): mixed
    {
        $prev = $this->directionLang;
        $this->directionLang = Lang::normalize($lang);
        try {
            return $fn();
        } finally {
            $this->directionLang = $prev;
        }
    }

    public function __construct(
        private readonly string $token,
        protected Logger $logger,
        private readonly ?Cache $cache = null,
        private readonly ?string $proxy = null,
    ) {}

    /** @param array<string, mixed> $params */
    public function call(string $method, array $params = [], bool $allowSleepRetry = false): ?object
    {
        $res = $this->httpCall($method, $params);

        $retryAfter = ($res !== null) ? ($res->parameters->retry_after ?? null) : null;
        if ($res !== null && empty($res->ok) && is_numeric($retryAfter)) {
            $retryAfter = (int)$retryAfter;
            if ($allowSleepRetry && $retryAfter > 0 && $retryAfter <= self::MAX_RETRY_AFTER) {
                $this->logger->warn("telegram {$method}: 429 flood, retrying after {$retryAfter}s");
                sleep($retryAfter);
                $res = $this->httpCall($method, $params);
            } else {
                $this->logger->warn("telegram {$method}: 429 flood (retry_after={$retryAfter})");
            }
        }

        if ($res !== null && empty($res->ok) && $method !== 'getUpdates') {
            $desc = (string)($res->description ?? 'unknown');
            if (!$this->isBenignError($desc)) {
                $this->logger->warn("telegram {$method}: {$desc}");
            }
        }
        return $res;
    }

    /**
     * فراخوانی دسته‌ای هم‌زمان با curl_multi
     * @param array<int|string, array{method: string, params?: array<string, mixed>}> $requests
     * @return array<int|string, ?object>
     */
    public function callBatch(array $requests, int $concurrency = 10): array
    {
        if ($requests === []) {
            return [];
        }

        if (static::class !== self::class || count($requests) === 1) {
            $results = [];
            foreach ($requests as $i => $req) {
                $method = (string)$req['method'];
                $res = $this->httpCall($method, (array)($req['params'] ?? []));
                if ($res !== null && empty($res->ok)) {
                    $desc = (string)($res->description ?? 'unknown');
                    if (!$this->isBenignError($desc)) {
                        $this->logger->warn("telegram {$method}: {$desc}");
                    }
                }
                $results[$i] = $res;
            }
            return $results;
        }

        $results = [];
        foreach (array_keys($requests) as $k) {
            $results[$k] = null;
        }

        foreach (array_chunk($requests, max(1, $concurrency), true) as $chunk) {
            $mh = curl_multi_init();
            $handles = [];
            foreach ($chunk as $idx => $req) {
                $method = (string)$req['method'];
                $prepared = self::preparePostFields((array)($req['params'] ?? []));
                $ch = curl_init();
                if ($ch === false) {
                    continue;
                }
                $opts = [
                    CURLOPT_URL            => 'https://api.telegram.org/bot' . $this->token . '/' . $method,
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => $prepared['fields'],
                    CURLOPT_HTTPHEADER     => $prepared['headers'],
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_TIMEOUT        => 20,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_ENCODING       => '',
                ];
                if (defined('CURLOPT_TCP_KEEPALIVE')) {
                    $opts[CURLOPT_TCP_KEEPALIVE] = 1;
                }
                if (defined('CURLOPT_TCP_NODELAY')) {
                    $opts[CURLOPT_TCP_NODELAY] = 1;
                }
                $this->applyCurlTls($opts);
                $this->applyCurlProxy($opts);
                curl_setopt_array($ch, $opts);
                curl_multi_add_handle($mh, $ch);
                $handles[$idx] = [$ch, $method];
            }

            $running = 0;
            do {
                $status = curl_multi_exec($mh, $running);
                if ($running > 0 && $status === CURLM_OK) {
                    if (curl_multi_select($mh, 0.5) === -1) {
                        usleep(10000);
                    }
                }
            } while ($running > 0 && $status === CURLM_OK);

            foreach ($handles as $idx => [$ch, $method]) {
                $body = curl_multi_getcontent($ch);
                $err = curl_error($ch);
                if ($body === null || $body === '' || $err !== '') {
                    if ($err !== '') {
                        $this->logger->error("telegram: {$err} ({$method})");
                    }
                    $results[$idx] = null;
                } else {
                    $json = json_decode((string)$body);
                    $res = is_object($json) ? $json : null;
                    if ($res !== null && empty($res->ok)) {
                        $desc = (string)($res->description ?? 'unknown');
                        if (!$this->isBenignError($desc)) {
                            $this->logger->warn("telegram {$method}: {$desc}");
                        }
                    }
                    $results[$idx] = $res;
                }
                curl_multi_remove_handle($mh, $ch);
                unset($ch);
            }
            curl_multi_close($mh);
        }

        return $results;
    }

    /** @param array<int, mixed> $opts */
    private function applyCurlProxy(array &$opts): void
    {
        if ($this->proxy !== null && $this->proxy !== '') {
            $opts[CURLOPT_PROXY] = $this->proxy;
        }
    }

    /**
     * تنظیم CA Bundle برای تایید امن TLS در محیط‌هایی که curl.cainfo در php.ini ست نشده (مثلاً ویندوز)
     * @param array<int, mixed> $opts
     */
    private function applyCurlTls(array &$opts): void
    {
        $ca = self::resolveCaBundle();
        if ($ca !== null) {
            $opts[CURLOPT_CAINFO] = $ca;
        }
    }

    public static function resolveCaBundle(): ?string
    {
        $iniCa = trim((string)ini_get('curl.cainfo'));
        if ($iniCa !== '' && is_file($iniCa)) {
            return null;
        }
        $envCa = getenv('UPLODERBOT_CAINFO');
        if ($envCa !== false && $envCa !== '' && is_file($envCa)) {
            return $envCa;
        }
        if (defined('UPLODERBOT_ROOT')) {
            $bundled = rtrim((string)UPLODERBOT_ROOT, '/\\') . '/deploy/cacert.pem';
            if (is_file($bundled)) {
                return $bundled;
            }
        }
        return null;
    }

    protected function isBenignError(string $description): bool
    {
        foreach (['message to delete not found', 'message to edit not found', 'message is not modified'] as $benign) {
            if (str_contains($description, $benign)) {
                return true;
            }
        }
        return false;
    }

    /**
     * آماده‌سازی بدنه POST: درخواست‌های غیرفایلی به‌صورت urlencoded سبک ارسال می‌شوند
     * و هدر Expect غیرفعال می‌شود تا تاخیر ۱ ثانیه‌ای Expect: 100-continue حذف شود.
     * @param array<string, mixed> $params
     * @return array{fields: string|array<string, mixed>, headers: list<string>, multipart: bool}
     */
    private static function preparePostFields(array $params): array
    {
        $filtered = [];
        $hasFile = false;
        foreach ($params as $k => $v) {
            if ($v === null) {
                continue;
            }
            if ($v instanceof \CURLFile) {
                $hasFile = true;
                $filtered[$k] = $v;
            } elseif (is_bool($v)) {
                $filtered[$k] = $v ? 'true' : 'false';
            } else {
                $filtered[$k] = $v;
            }
        }
        if ($hasFile) {
            return ['fields' => $filtered, 'headers' => ['Expect:'], 'multipart' => true];
        }
        return [
            'fields'    => http_build_query($filtered, '', '&', PHP_QUERY_RFC3986),
            'headers'   => ['Expect:', 'Content-Type: application/x-www-form-urlencoded; charset=utf-8'],
            'multipart' => false,
        ];
    }

    /** @param array<string, mixed> $params */
    protected function httpCall(string $method, array $params): ?object
    {
        $prepared = self::preparePostFields($params);
        $url = 'https://api.telegram.org/bot' . $this->token . '/' . $method;
        $isPoll = $method === 'getUpdates';
        $timeout = ($isPoll || $method === 'sendDocument') ? 60 : 15;
        // 7: connect fail, 28: timeout, 35: TLS handshake EOF, 52: empty reply, 55/56: send/recv error, 97: proxy hiccup
        $transientErrnos = [7, 28, 35, 52, 55, 56, 97];
        $maxAttempts = $isPoll ? 1 : 3;

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $useDedicated = $prepared['multipart'];
            if ($useDedicated) {
                $ch = curl_init();
                if ($ch === false) {
                    return null;
                }
                $this->configureBaseHandle($ch, $timeout);
            } else {
                $slot = $isPoll ? $this->pollHandle : $this->curlHandle;
                if ($slot === null) {
                    $slot = curl_init();
                    if ($slot === false) {
                        return null;
                    }
                    $this->configureBaseHandle($slot, $timeout);
                    if ($isPoll) {
                        $this->pollHandle = $slot;
                    } else {
                        $this->curlHandle = $slot;
                    }
                }
                $ch = $slot;
            }

            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $prepared['headers']);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $prepared['fields']);
            $res = curl_exec($ch);
            if ($res !== false) {
                $json = json_decode((string)$res);
                return is_object($json) ? $json : null;
            }
            $errno = curl_errno($ch);
            $errMsg = curl_error($ch);
            if (!$useDedicated) {
                if ($isPoll) {
                    $this->pollHandle = null;
                } else {
                    $this->curlHandle = null;
                }
            }
            if ($attempt < ($maxAttempts - 1) && in_array($errno, $transientErrnos, true)) {
                usleep(($attempt + 1) * 150000);
                continue;
            }
            $this->logger->error("telegram: {$errMsg} ({$method})");
            return null;
        }
        return null;
    }

    private function configureBaseHandle(\CurlHandle $ch, int $timeout): void
    {
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING       => '',
        ];
        if (defined('CURLOPT_TCP_KEEPALIVE')) {
            $opts[CURLOPT_TCP_KEEPALIVE] = 1;
        }
        if (defined('CURLOPT_TCP_NODELAY')) {
            $opts[CURLOPT_TCP_NODELAY] = 1;
        }
        $this->applyCurlTls($opts);
        $this->applyCurlProxy($opts);
        curl_setopt_array($ch, $opts);
    }

    // ================== متدهای راحتی ==================

    public function sendText(string $text, ?string $keyboard = null, ?int $replyTo = null, int|string|null $chatId = null, string $parseMode = 'HTML'): ?object
    {
        $formatted = $parseMode === 'HTML'
            ? Bidi::formatHtml($text, $this->directionLang)
            : Bidi::formatPlain($text, $this->directionLang);
        return $this->call('sendMessage', [
            'chat_id'                  => $chatId,
            'text'                     => $formatted,
            'reply_markup'             => $keyboard,
            'reply_to_message_id'      => $replyTo,
            'parse_mode'               => $parseMode,
            'disable_web_page_preview' => true,
        ]);
    }

    public function editText(int|string $messageId, string $text, ?string $keyboard = null, int|string|null $chatId = null): ?object
    {
        return $this->call('editMessageText', [
            'chat_id'      => $chatId,
            'message_id'   => $messageId,
            'text'         => Bidi::formatHtml($text, $this->directionLang),
            'reply_markup' => $keyboard,
            'parse_mode'   => 'HTML',
        ]);
    }

    public function deleteMessage(int|string $messageId, int|string|null $chatId = null): ?object
    {
        return $this->call('deleteMessage', [
            'chat_id'    => $chatId,
            'message_id' => $messageId,
        ]);
    }

    public function answerCallback(string $callbackId, string $text = '', bool $alert = false): ?object
    {
        if ($callbackId === '') {
            return null;
        }
        $params = ['callback_query_id' => $callbackId];
        if ($text !== '') {
            $params['text'] = Bidi::formatPlain($text, $this->directionLang);
            $params['show_alert'] = $alert;
        }
        return $this->call('answerCallbackQuery', $params);
    }

    /** @param array<int, array<string, mixed>> $results */
    public function answerInlineQuery(string $inlineQueryId, array $results, int $cacheTime = 5, bool $isPersonal = true, string $nextOffset = ''): ?object
    {
        if ($inlineQueryId === '') {
            return null;
        }
        $params = [
            'inline_query_id' => $inlineQueryId,
            'results'         => (string)json_encode($results, JSON_UNESCAPED_UNICODE),
            'cache_time'      => $cacheTime,
            'is_personal'     => $isPersonal,
        ];
        if ($nextOffset !== '') {
            $params['next_offset'] = $nextOffset;
        }
        return $this->call('answerInlineQuery', $params);
    }

    public function editReplyMarkup(int|string $messageId, string $keyboard, int|string|null $chatId = null): ?object
    {
        return $this->call('editMessageReplyMarkup', [
            'chat_id'      => $chatId,
            'message_id'   => $messageId,
            'reply_markup' => $keyboard,
        ]);
    }

    /** @param array<string, mixed> $extra */
    public function sendMedia(string $type, int|string $chatId, string $fileId, array $extra = []): ?object
    {
        if (isset($extra['caption']) && is_string($extra['caption']) && $extra['caption'] !== '') {
            $isHtml = (($extra['parse_mode'] ?? '') === 'HTML');
            $formatted = $isHtml
                ? Bidi::formatHtml($extra['caption'], $this->directionLang)
                : Bidi::formatPlain($extra['caption'], $this->directionLang);
            $extra['caption'] = Bidi::limitCaption($formatted, 1024);
        }
        $params = array_merge(['chat_id' => $chatId, $type => $fileId], $extra);
        return $this->call(self::sendMethod($type), $params);
    }

    /** ارسال فایل محلی (مثلاً بکاپ دیتابیس) با multipart/CURLFile */
    public function sendDocumentFile(int|string $chatId, string $filePath, ?string $caption = null): ?object
    {
        if (!is_file($filePath)) {
            return null;
        }
        $doc = static::class !== self::class ? basename($filePath) : new \CURLFile($filePath);
        $formattedCap = ($caption !== null && $caption !== '')
            ? Bidi::limitCaption(Bidi::formatHtml($caption, $this->directionLang), 1024)
            : $caption;
        return $this->call('sendDocument', [
            'chat_id'    => $chatId,
            'document'   => $doc,
            'caption'    => $formattedCap,
            'parse_mode' => 'HTML',
        ]);
    }

    /** @param array<int, array<string, mixed>> $media */
    public function sendAlbum(int|string $chatId, array $media): ?object
    {
        foreach ($media as &$item) {
            if (isset($item['caption']) && is_string($item['caption']) && $item['caption'] !== '') {
                $isHtml = (($item['parse_mode'] ?? '') === 'HTML');
                $formatted = $isHtml
                    ? Bidi::formatHtml($item['caption'], $this->directionLang)
                    : Bidi::formatPlain($item['caption'], $this->directionLang);
                $item['caption'] = Bidi::limitCaption($formatted, 1024);
            }
        }
        unset($item);
        return $this->call('sendMediaGroup', [
            'chat_id' => $chatId,
            'media'   => (string)json_encode($media, JSON_UNESCAPED_UNICODE),
        ]);
    }

    public function copyMessage(int|string $toChat, int|string $fromChat, int $messageId, bool $allowSleepRetry = false): ?object
    {
        return $this->call('copyMessage', [
            'chat_id'      => $toChat,
            'from_chat_id' => $fromChat,
            'message_id'   => $messageId,
        ], $allowSleepRetry);
    }

    public function forwardMessage(int|string $toChat, int|string $fromChat, int $messageId, bool $allowSleepRetry = false): ?object
    {
        return $this->call('forwardMessage', [
            'chat_id'      => $toChat,
            'from_chat_id' => $fromChat,
            'message_id'   => $messageId,
        ], $allowSleepRetry);
    }

    public function getChatMember(int|string $chatId, int $userId): ?object
    {
        return $this->call('getChatMember', ['chat_id' => $chatId, 'user_id' => $userId]);
    }

    public function getChatMemberCount(int|string $chatId): int
    {
        $res = $this->call('getChatMemberCount', ['chat_id' => Channel::normalizeChannelId((string)$chatId)]);
        return ($res && !empty($res->ok)) ? (int)($res->result ?? 0) : 0;
    }

    public function getMe(): ?object
    {
        if ($this->me !== null) {
            return $this->me;
        }
        $res = $this->call('getMe');
        if ($res && !empty($res->ok)) {
            $this->me = $res;
        }
        return $res;
    }

    // ================== مقادیر کش‌شده ==================

    public function botUsername(): string
    {
        if ($this->username !== null) {
            return $this->username;
        }
        $cacheKey = 'bot_username:' . substr(sha1($this->token), 0, 12);
        if ($this->cache !== null) {
            $cached = $this->cache->get($cacheKey);
            if ($cached !== null && $cached !== '') {
                return $this->username = $cached;
            }
        }
        $me = $this->getMe();
        $uname = ($me && !empty($me->ok)) ? (string)($me->result->username ?? '') : '';
        if ($uname !== '') {
            $this->username = $uname;
            $this->cache?->set($cacheKey, $uname, self::BOT_USERNAME_TTL);
            return $this->username;
        }
        return $this->username = 'bot';
    }

    public function channelLink(string $channel): string
    {
        if (!is_numeric($channel)) {
            return 'https://t.me/' . str_replace('@', '', $channel);
        }
        $norm = Channel::normalizeChannelId($channel);
        $key = 'invite:' . $norm;
        if ($this->cache !== null) {
            $cached = $this->cache->get($key);
            if ($cached !== null && $cached !== '') {
                return $cached;
            }
        }
        $res = $this->call('getChat', ['chat_id' => $norm]);
        $link = (string)($res->result->invite_link ?? '');
        if ($link !== '') {
            $this->cache?->set($key, $link, self::INVITE_TTL);
        }
        return $link;
    }

    public function botIsAdminOf(string $channel): bool
    {
        $me = $this->getMe();
        if (!$me || empty($me->ok)) {
            return false;
        }
        $res = $this->getChatMember(Channel::normalizeChannelId($channel), (int)$me->result->id);
        return in_array($res->result->status ?? '', ['administrator', 'creator'], true);
    }

    public static function sendMethod(string $type): string
    {
        $enum = MediaType::tryFrom($type);
        return $enum !== null ? $enum->sendMethod() : 'sendDocument';
    }
}
