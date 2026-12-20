<?php
declare(strict_types=1);

namespace Uploderbot\Plugins\Sample;

use Uploderbot\Core\App;
use Uploderbot\Core\PluginInterface;
use Uploderbot\Core\PluginManager;

/**
 * افزونه نمونه — الگوی نوشتن افزونه برای uploderbot
 */
final class Plugin implements PluginInterface
{
    #[\Override]
    public function name(): string
    {
        return 'Sample';
    }

    #[\Override]
    public function description(): string
    {
        return 'افزونه نمونه: لاگ تحویل‌ها + فرمان /ping';
    }

    #[\Override]
    public function boot(App $app, PluginManager $manager): void
    {
        $manager->on('after_delivery', static function (array $payload): bool {
            /** @var App $app */
            $app = $payload['app'];
            $code = (string)($payload['code'] ?? '');
            $ctx = $payload['ctx'];
            $app->logger()->info("delivery: code={$code} user={$ctx->fromId()}");
            return false;
        });

        $app->router()->command('/ping', static function ($app, $ctx): void {
            $app->api()->sendText('pong 🏓', null, null, $ctx->chatId());
        });
    }
}
