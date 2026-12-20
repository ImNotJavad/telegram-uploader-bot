<?php
declare(strict_types=1);

namespace Uploderbot\Core\Middleware;

use Uploderbot\Core\Context;
use Uploderbot\Core\MiddlewareInterface;
use Uploderbot\Core\UpdatePipelineContext;

/**
 * واکشی کاربر + وضعیت ساب‌ادمین در یک کوئری واحد و ساخت Context
 */
final class LoadUserContextMiddleware implements MiddlewareInterface
{
    public function process(UpdatePipelineContext $state, callable $next): void
    {
        $app = $state->app;
        $update = $state->update;
        $userId = $update->fromId();
        $isOwner = $app->auth()->isOwner($userId);

        if ($userId > 0) {
            $lookup = $app->users()->findWithAdmin($userId);
            $user = $lookup['user'];
            $isAdmin = $isOwner || $lookup['is_subadmin'];
            if ($user !== null && ($update->isMessage() || $update->isCallback())) {
                if ((int)($user['last_seen'] ?? 0) === 0 || (int)($user['left_at'] ?? 0) > 0 || !empty($user['is_blocked']) || $app->cache()->get("u_seen:{$userId}") === null) {
                    $app->users()->touchActivity($userId, $update->firstName(), $update->username());
                    $user['last_seen'] = time();
                    $user['is_blocked'] = 0;
                    $user['left_at'] = 0;
                    $app->cache()->set("u_seen:{$userId}", '1', 300);
                }
            }
        } else {
            $user = null;
            $isAdmin = $isOwner;
        }

        $state->ctx = new Context(
            $update,
            $user,
            $isAdmin,
            $isOwner,
            null,
            null,
            $app->settings(),
            $app->users(),
            '',
            $app->api()
        );
        $app->api()->setDirectionLang($state->ctx->lang());

        $next();
    }
}
