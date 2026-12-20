<?php
declare(strict_types=1);

namespace Uploderbot\Shared;

use Uploderbot\Core\App;
use Uploderbot\Core\Cache;
use Uploderbot\Core\Config;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;

/**
 * ساخت لینک‌های ربات (لینک عمیق دانلود + کوتاه‌کننده)
 */
final class Link
{
    public static function download(string $botUsername, string $code): string
    {
        return 'https://t.me/' . ltrim($botUsername, '@') . '?start=dl_' . $code;
    }

    public static function dl(App $app, string $code, ?bool $short = null): string
    {
        return self::dlFor($app->api(), $app->settings(), $app->cache(), $app->config(), $code, $short);
    }

    public static function dlFor(
        TelegramAPI $api,
        Settings $settings,
        Cache $cache,
        Config $config,
        string $code,
        ?bool $short = null,
    ): string {
        $short ??= $settings->flag('shortlink');
        $url = 'https://t.me/' . $api->botUsername() . '?start=dl_' . $code;
        return $short ? self::shortenUrl($cache, $config, $url) : $url;
    }

    public static function shorten(App $app, string $url): string
    {
        return self::shortenUrl($app->cache(), $app->config(), $url);
    }

    public const int SHORTENER_COOLDOWN = 300;

    public static function shortenUrl(Cache $cache, Config $config, string $url): string
    {
        $shortener = (array)$config->get('shortener', []);
        if (empty($shortener['enabled']) || empty($shortener['api'])) {
            return $url;
        }
        $patterns = [(string)$shortener['api']];
        $fallback = $shortener['fallback_api'] ?? null;
        if (is_string($fallback) && $fallback !== '') {
            $patterns[] = $fallback;
        } elseif (is_array($fallback)) {
            foreach ($fallback as $fb) {
                if (is_string($fb) && $fb !== '') {
                    $patterns[] = $fb;
                }
            }
        }

        $connectTimeout = max(1, min(5, (int)($shortener['connect_timeout'] ?? 2)));
        $timeout = max(1, min(8, (int)($shortener['timeout'] ?? 3)));
        $cooldown = max(30, (int)($shortener['cooldown'] ?? self::SHORTENER_COOLDOWN));
        $ca = TelegramAPI::resolveCaBundle();
        $proxy = trim((string)$config->get('proxy', ''));

        foreach ($patterns as $apiPattern) {
            $cacheKey = 'short:' . md5($apiPattern . '|' . $url);
            $cached = $cache->get($cacheKey);
            if ($cached !== null && $cached !== '') {
                return $cached;
            }
            $cbKey = 'short_cb:' . md5($apiPattern);
            if ($cache->get($cbKey) !== null) {
                continue;
            }
            $ch = curl_init(str_replace('{url}', urlencode($url), $apiPattern));
            if ($ch === false) {
                continue;
            }
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => $connectTimeout,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER     => ['Expect:'],
            ];
            if (defined('CURLOPT_TCP_NODELAY')) {
                $opts[CURLOPT_TCP_NODELAY] = 1;
            }
            if ($ca !== null) {
                $opts[CURLOPT_CAINFO] = $ca;
            }
            if ($proxy !== '') {
                $opts[CURLOPT_PROXY] = $proxy;
            }
            curl_setopt_array($ch, $opts);
            $res = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            unset($ch);

            if ($res !== false && $httpCode >= 200 && $httpCode < 300) {
                $shortUrl = trim((string)$res);
                if (
                    (str_starts_with($shortUrl, 'http://') || str_starts_with($shortUrl, 'https://'))
                    && strlen($shortUrl) < 500
                    && !preg_match('/\s/', $shortUrl)
                ) {
                    $cache->set($cacheKey, $shortUrl, 604800);
                    return $shortUrl;
                }
            }
            // سرویس کوتاه‌کننده در دسترس نبود: بازکردن Circuit Breaker تا آپلودها و لیست برترین‌ها قفل نشوند
            $cache->set($cbKey, '1', $cooldown);
        }
        return $url;
    }
}
