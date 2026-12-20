<?php
declare(strict_types=1);

namespace Uploderbot\Shared;

use Uploderbot\Core\Cache;
use Uploderbot\Shared\Keyboard;
use Uploderbot\Shared\Lang;
use Uploderbot\Core\Settings;
use Uploderbot\Core\TelegramAPI;

/**
 * قفل عضویت اجباری و ابزارهای چنل
 */
final class Channel
{
    public const int JOIN_CACHE_TTL = 15;

    public static function normalizeChannelId(string $channel): string
    {
        if ($channel === '' || str_starts_with($channel, '@') || !is_numeric($channel)) {
            return $channel;
        }
        if (str_starts_with($channel, '-100')) {
            return $channel;
        }
        return '-100' . ltrim($channel, '-');
    }

    public static function joinOk(TelegramAPI $api, Settings $settings, int $userId, ?Cache $cache = null): bool
    {
        $channels = self::lockedChannels($settings);
        if ($channels === []) {
            return true;
        }
        $cacheKey = 'join_ok:' . $userId . ':' . md5(implode('|', $channels));
        if ($cache !== null && $cache->get($cacheKey) === '1') {
            return true;
        }

        $requests = [];
        foreach ($channels as $idx => $channel) {
            $requests[$idx] = [
                'method' => 'getChatMember',
                'params' => [
                    'chat_id' => self::normalizeChannelId($channel),
                    'user_id' => $userId,
                ],
            ];
        }

        $responses = count($requests) === 1
            ? [0 => $api->getChatMember((string)$requests[0]['params']['chat_id'], $userId)]
            : $api->callBatch($requests, min(10, count($requests)));

        foreach ($channels as $idx => $channel) {
            $res = $responses[$idx] ?? null;
            if ($res !== null && empty($res->ok)) {
                $code = (int)($res->error_code ?? 0);
                if (in_array($code, [400, 403], true)) {
                    $ownerId = $settings->int('owner', 0);
                    $alertKey = 'ch_err_alert:' . md5($channel);
                    if ($ownerId > 0 && ($cache === null || $cache->get($alertKey) === null)) {
                        $cache?->set($alertKey, '1', 3600);
                        $safeCh = htmlspecialchars($channel, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $ownerLang = $api->directionLang();
                        $api->sendText(Lang::t('join_err_owner_alert', $ownerLang, ['CH' => $safeCh, 'CODE' => $code]), null, null, $ownerId);
                    }
                    continue;
                }
            }
            $status = (string)($res->result->status ?? 'left');
            if (!in_array($status, ['member', 'administrator', 'creator'], true)) {
                return false;
            }
        }
        $cache?->set($cacheKey, '1', self::JOIN_CACHE_TTL);
        return true;
    }

    public static function joinKeyboard(TelegramAPI $api, Settings $settings, ?string $cbData = null, string $lang = 'fa'): string
    {
        $channels = self::lockedChannels($settings);
        $rows = [];
        $i = 1;
        foreach ($channels as $channel) {
            $url = $api->channelLink($channel);
            if ($url === '') {
                continue;
            }
            $name = $i <= 9 ? Lang::t('join_ord_' . $i, $lang) : ($lang === 'en' ? '#' . $i : (string)$i);
            $rows[] = [['text' => Lang::t('join_channel_btn', $lang, ['NAME' => $name]), 'url' => $url]];
            $i++;
        }
        $rows[] = [['text' => Lang::t('join_confirm_btn', $lang), 'callback_data' => $cbData ?: 'join|']];
        return Keyboard::inline($rows);
    }

    public static function joinConfirmData(): string
    {
        return 'join|';
    }

    public static function seenChannelLink(TelegramAPI $api, Settings $settings): string
    {
        $channel = (string)$settings->get('seen_channel', '');
        return $channel === '' ? '' : $api->channelLink($channel);
    }

    /** @return array<int, string> */
    public static function lockedChannels(Settings $settings): array
    {
        return array_values(array_filter(explode('|', (string)$settings->get('channels', ''))));
    }
}
