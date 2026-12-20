<?php
declare(strict_types=1);

namespace Uploderbot\Core\Middleware;

use Uploderbot\Core\MiddlewareInterface;
use Uploderbot\Core\UpdatePipelineContext;
use Uploderbot\Shared\Lang;

/**
 * گارد خاموش‌بودن ربات با پشتیبانی از متن اختصاصی offline_text
 */
final class BotStatusMiddleware implements MiddlewareInterface
{
    public function process(UpdatePipelineContext $state, callable $next): void
    {
        $ctx = $state->ctx;
        $app = $state->app;
        if ($ctx === null || $ctx->isAdmin || $app->settings()->get('status', 'on') !== 'off') {
            $next();
            return;
        }
        if ($ctx->update->isInlineQuery()) {
            $app->api()->answerInlineQuery($ctx->update->inlineQueryId(), [], 5, true);
            return;
        }
        if ($ctx->isActionable()) {
            if ($ctx->isCallback()) {
                $app->api()->answerCallback($ctx->callbackId());
            }
            $custom = (string)$app->settings()->get('offline_text', '');
            $app->api()->sendText($custom !== '' ? $custom : Lang::t('bot_off', $ctx->lang()), null, null, $ctx->chatId());
            return;
        }
        $next();
    }
}
