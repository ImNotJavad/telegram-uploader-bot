<?php
declare(strict_types=1);

namespace Uploderbot\Core\Middleware;

use Uploderbot\Core\MiddlewareInterface;
use Uploderbot\Core\UpdatePipelineContext;
use Uploderbot\Shared\Lang;

/**
 * گارد کاربران مسدودشده (فقط برای غیر ادمین‌ها)
 */
final class BanGuardMiddleware implements MiddlewareInterface
{
    public function process(UpdatePipelineContext $state, callable $next): void
    {
        $ctx = $state->ctx;
        $app = $state->app;
        if ($ctx !== null && !$ctx->isAdmin && ($ctx->user['ban'] ?? null) === 'yes') {
            if ($ctx->update->isInlineQuery()) {
                $app->api()->answerInlineQuery($ctx->update->inlineQueryId(), [], 5, true);
                return;
            }
            if ($ctx->isActionable()) {
                if ($ctx->isCallback()) {
                    $app->api()->answerCallback($ctx->callbackId());
                }
                $app->api()->sendText(Lang::t('banned', $ctx->lang()), null, null, $ctx->chatId());
                return;
            }
        }
        $next();
    }
}
