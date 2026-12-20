<?php
declare(strict_types=1);

namespace Uploderbot\Core\Middleware;

use Uploderbot\Core\MiddlewareInterface;
use Uploderbot\Core\UpdatePipelineContext;
use Uploderbot\Shared\Lang;

/**
 * گارد انتی‌اسپم (پشتیبانی از Redis بدون نوشتن روی DB + تشدید دومرحله‌ای میوت و بن)
 */
final class AntiSpamMiddleware implements MiddlewareInterface
{
    public const int MUTE_HITS    = 5;
    public const int MUTE_SECONDS = 300;
    public const int BAN_STRIKES  = 2;

    public function process(UpdatePipelineContext $state, callable $next): void
    {
        $ctx = $state->ctx;
        $app = $state->app;
        if ($ctx === null || $ctx->isAdmin || !$ctx->isActionable() || !$app->settings()->flag('antispam')) {
            $next();
            return;
        }

        $uid = $ctx->fromId();
        $cache = $app->cache();
        $interval = max(1, $app->settings()->int('antispam_time', 1));
        $state->antispamInterval = $interval;

        if ($cache->get("spam_mute:{$uid}") !== null) {
            return;
        }

        $useRedis = $cache->hasRedis();
        $isFlooding = $useRedis
            ? $cache->get("flood:{$uid}") !== null
            : ((int)($ctx->user['flood'] ?? 0) > time());

        if ($isFlooding) {
            $hits = $cache->increment("spam_hits:{$uid}", 60);
            if ($hits >= self::MUTE_HITS) {
                $strikes = $cache->increment("spam_strikes:{$uid}", 3600);
                $cache->forget("spam_hits:{$uid}");
                if ($strikes >= self::BAN_STRIKES && $ctx->userExists()) {
                    $app->users()->setBan($uid, 'yes');
                    $cache->forget("spam_strikes:{$uid}");
                    $cache->forget("spam_mute:{$uid}");
                    $app->api()->sendText(Lang::t('spam_auto_banned', $ctx->lang()), null, null, $ctx->chatId());
                } else {
                    $cache->set("spam_mute:{$uid}", '1', self::MUTE_SECONDS);
                    $app->api()->sendText(Lang::t('spam_temp_muted', $ctx->lang()), null, null, $ctx->chatId());
                }
            }
            return;
        }

        if ($cache->hasRedis()) {
            $cache->set("flood:{$uid}", '1', $interval);
        } elseif ($ctx->userExists()) {
            $app->users()->setFlood($uid, time() + $interval);
        }

        $next();
    }
}
