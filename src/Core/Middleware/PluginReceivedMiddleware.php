<?php
declare(strict_types=1);

namespace Uploderbot\Core\Middleware;

use Uploderbot\Core\MiddlewareInterface;
use Uploderbot\Core\UpdatePipelineContext;

/**
 * اجرای هوک قابل لغو update.received برای افزونه‌ها پیش از مسیریابی
 */
final class PluginReceivedMiddleware implements MiddlewareInterface
{
    public function process(UpdatePipelineContext $state, callable $next): void
    {
        $ctx = $state->ctx;
        $app = $state->app;
        if ($ctx !== null && $app->plugins()->fire('update.received', ['app' => $app, 'ctx' => $ctx])) {
            return;
        }
        $next();
    }
}
