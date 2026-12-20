<?php
declare(strict_types=1);

namespace Uploderbot\Core\Middleware;

use Uploderbot\Core\MiddlewareInterface;
use Uploderbot\Core\UpdatePipelineContext;

/**
 * ثبت خودکار کاربر جدید در اولین تعامل و تنظیم flood اولیه
 */
final class AutoRegisterMiddleware implements MiddlewareInterface
{
    public function process(UpdatePipelineContext $state, callable $next): void
    {
        $ctx = $state->ctx;
        $app = $state->app;
        if ($ctx !== null && $ctx->isActionable() && !$ctx->userExists()) {
            $userId = $ctx->fromId();
            if ($userId > 0) {
                $ctx->user = $app->users()->ensure($userId, $ctx->date, $ctx->firstName(), $ctx->update->username());
                $app->cache()->set("u_seen:{$userId}", '1', 300);
                if ($state->antispamInterval > 0) {
                    if ($app->cache()->hasRedis()) {
                        $app->cache()->set("flood:{$userId}", '1', $state->antispamInterval);
                    } else {
                        $until = time() + $state->antispamInterval;
                        $app->users()->setFlood($userId, $until);
                        $ctx->user['flood'] = $until;
                    }
                }
                $app->plugins()->fire('user.registered', ['app' => $app, 'ctx' => $ctx]);
            }
        }
        $next();
    }
}
