<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\App;
use Uploderbot\Core\Context;
use Uploderbot\Core\PluginManager;
use Uploderbot\Core\TelegramAPI;
use Uploderbot\Shared\Lang;

/**
 * سرویس ناوبری پنل ادمین (صفحه اصلی + صفحات) و رویداد تغییر تنظیمات
 */
final class PanelService
{
    public function __construct(
        private readonly App $app,
        private readonly TelegramAPI $api,
        private readonly PluginManager $plugins,
    ) {}

    public function home(Context $ctx): void
    {
        $lang = $ctx->lang();
        $ctx->clearStep();
        $kb = $this->homeKeyboard($ctx->isOwner, $lang);
        $this->api->sendText(Lang::t('panel_home_text', $lang), $kb, null, $ctx->chatId());
    }

    /** باز کردن یکی از صفحات پنل (media, locks, settings, broadcast, admins) */
    public function openPage(Context $ctx, string $page): void
    {
        $lang = $ctx->lang();
        $title = PanelView::pageTitle($page, $lang);
        if ($title === null) {
            $this->home($ctx);
            return;
        }
        $ctx->clearStep();
        $kb = PanelView::pageKeyboard($page, $ctx->isOwner, $lang);
        $this->api->sendText($title, $kb, null, $ctx->chatId());
    }

    public function homeKeyboard(bool $isOwner, string $lang = 'fa'): string
    {
        return PanelView::homeKeyboard($isOwner, $lang);
    }

    public function notifySettingChanged(string $key, mixed $value): void
    {
        $this->plugins->fire('settings.updated', [
            'app'   => $this->app,
            'key'   => $key,
            'value' => $value,
        ]);
    }
}
