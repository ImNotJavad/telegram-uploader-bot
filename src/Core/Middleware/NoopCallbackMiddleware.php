<?php
declare(strict_types=1);

namespace Uploderbot\Core\Middleware;

use Uploderbot\Core\MiddlewareInterface;
use Uploderbot\Core\UpdatePipelineContext;

/**
 * مسیر سریع دکمه‌های شیشه‌ای بی‌عملکرد (noop) بدون نیاز به کوئری دیتابیس
 */
final class NoopCallbackMiddleware implements MiddlewareInterface
{
    public function process(UpdatePipelineContext $state, callable $next): void
    {
        $update = $state->update;
        if ($update->isCallback() && $update->callbackData() === 'noop') {
            $state->app->api()->answerCallback($update->callbackId());
            return;
        }
        $next();
    }
}
