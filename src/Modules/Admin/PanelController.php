<?php
declare(strict_types=1);

namespace Uploderbot\Modules\Admin;

use Uploderbot\Core\Context;


/**
 * ناوبری پنل: باز کردن پنل، بازگشت به خانه و باز کردن صفحات
 */
final class PanelController
{
    public function __construct(
        private readonly PanelService $panel,
    ) {}

    public function open(Context $ctx): void
    {
        $this->panel->home($ctx);
    }

    public function home(Context $ctx): void
    {
        $this->panel->home($ctx);
    }

    /** باز کردن یک صفحه از پنل (media, locks, settings, broadcast, admins) */
    public function page(Context $ctx, string $page): void
    {
        $this->panel->openPage($ctx, $page);
    }
}
