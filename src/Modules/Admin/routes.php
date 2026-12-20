<?php
declare(strict_types=1);

/**
 * مسیرهای پنل ادمین، تنظیمات متادیتامحور، چنل رسانه، تبلیغات، متن‌ها، RBAC و UTM (دوزبانه FA + EN)
 *
 * @var Uploderbot\Core\App      $app
 * @var Uploderbot\Core\Router   $router
 * @var array<string, mixed>     $adminOnly
 * @var array<string, mixed>     $ownerOnly
 * @var array<string, mixed>     $ownerGate
 * @var callable(string): array  $permRoute
 */

use Uploderbot\Core\App;
use Uploderbot\Core\Context;
use Uploderbot\Modules\Admin\AdminsController;
use Uploderbot\Modules\Admin\AdsController;
use Uploderbot\Modules\Admin\BlockController;
use Uploderbot\Modules\Admin\ChannelController;
use Uploderbot\Modules\Admin\PanelController;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Modules\Admin\RbacController;
use Uploderbot\Modules\Admin\SettingsSchemaController;
use Uploderbot\Modules\Admin\TextsController;
use Uploderbot\Modules\Admin\UtmController;

$router->command('/panel', [PanelController::class, 'open'], $adminOnly);
$router->textKey('btn_enter_panel', [PanelController::class, 'open'], $adminOnly);
$router->textKey('btn_back', [PanelController::class, 'open'], $adminOnly);

foreach (PanelView::PAGE_LABEL_KEYS as $pageKey => $labelKey) {
    if (in_array($pageKey, PanelView::OWNER_ONLY_PAGES, true)) {
        $pageOpts = $ownerOnly;
    } elseif (in_array($pageKey, ['media', 'locks', 'settings', 'channel'], true)) {
        $pageOpts = $permRoute($pageKey);
    } else {
        $pageOpts = $adminOnly;
    }
    if ($pageKey === 'channel') {
        $router->textKey($labelKey, static function (App $a, Context $c): void {
            $a->make(ChannelController::class)->menu($c);
        }, $pageOpts);
        continue;
    }
    if ($pageKey === 'texts') {
        continue;
    }
    $router->textKey($labelKey, static function (App $a, Context $c) use ($pageKey): void {
        $a->make(PanelController::class)->page($c, $pageKey);
    }, $pageOpts);
}

/** @var SettingsSchemaController $schemaController */
$schemaController = $app->make(SettingsSchemaController::class);
$schemaController->registerSchemaRoutes($router, $app->schema());

$router->textKey('btn_auto_del', static function (App $a, Context $c): void {
    $lang = $c->lang();
    $a->api()->sendText(PanelView::schemaMenuText('delTimer', $lang), PanelView::delTimer($a->settings(), $lang), null, $c->chatId());
}, $permRoute('settings'));

$router->textKey('btn_antispam', static function (App $a, Context $c): void {
    $lang = $c->lang();
    $a->api()->sendText(PanelView::schemaMenuText('spam', $lang), PanelView::spam($a->settings(), $lang), null, $c->chatId());
}, $permRoute('settings'));

$router->textKey('btn_top_settings', static function (App $a, Context $c): void {
    $lang = $c->lang();
    $a->api()->sendText(PanelView::schemaMenuText('top', $lang), PanelView::top($a->settings(), $lang), null, $c->chatId());
}, $permRoute('settings'));

$router->textKey('btn_like_settings', static function (App $a, Context $c): void {
    $lang = $c->lang();
    $a->api()->sendText(PanelView::schemaMenuText('like', $lang), PanelView::like($a->settings()->flag('like_active'), $lang), null, $c->chatId());
}, $permRoute('settings'));

$router->command('/inline', static function (App $a, Context $c): void {
    $lang = $c->lang();
    $a->api()->sendText(PanelView::schemaMenuText('inline', $lang), PanelView::inlineToggleKb($a->settings()->flag('inline_active'), $lang), null, $c->chatId());
}, $permRoute('settings'));

$router->textKey('btn_bot_on', [SettingsSchemaController::class, 'botOn'], $ownerOnly);
$router->textKey('btn_bot_off', [SettingsSchemaController::class, 'botOff'], $ownerOnly);

// مسدودسازی کاربران
$router->textKey('btn_ban', [BlockController::class, 'askBan'], $ownerOnly);
$router->textKey('btn_unban', [BlockController::class, 'askUnban'], $ownerOnly);
$router->step('block|', [BlockController::class, 'save'], $ownerOnly);

// متن‌ها
$router->textKey('btn_texts', [TextsController::class, 'menu'], $adminOnly);
foreach (TextsController::textButtons($app->schema()) as $btn) {
    $router->text($btn, static function (App $a, Context $c) use ($btn): void {
        $a->make(TextsController::class)->ask($c, $btn);
    }, $adminOnly);
}
$router->step('text|', [TextsController::class, 'save'], $adminOnly);

// تبلیغات
$router->textKey('btn_ads_settings', [AdsController::class, 'menu'], $permRoute('settings'));
$router->textKey('btn_ad_enable', [AdsController::class, 'activate'], $permRoute('settings'));
$router->textKey('btn_ad_disable', [AdsController::class, 'deactivate'], $permRoute('settings'));
$router->textKey('btn_ad_delete', [AdsController::class, 'deleteBanner'], $permRoute('settings'));
$router->textKey('btn_ad_banner', [AdsController::class, 'bannerAsk'], $permRoute('settings'));
$router->step('setbanner', [AdsController::class, 'bannerSave'], $permRoute('settings'));

// چنل رسانه، گروه لاگ و کانال ذخیره
$router->textKey('btn_ch_list', [ChannelController::class, 'listAll'], $permRoute('channel'));
$router->textKey('btn_ch_get', [ChannelController::class, 'getMediaChannel'], $permRoute('channel'));
$router->textKey('btn_ch_set', [ChannelController::class, 'setMediaChannelAsk'], $permRoute('channel'));
$router->step('setch', [ChannelController::class, 'setMediaChannelSave'], $permRoute('channel'));
$router->textKey('btn_ch_del', [ChannelController::class, 'deleteMediaChannelAsk'], $permRoute('channel'));
$router->step('delch', [ChannelController::class, 'deleteMediaChannelSave'], $permRoute('channel'));
$router->callback('set_log_group', [ChannelController::class, 'setLogGroupAsk'], $ownerOnly);
$router->step('set_log_group', [ChannelController::class, 'setLogGroupSave'], $ownerOnly);
$router->callback('set_storage_ch', [ChannelController::class, 'setStorageChAsk'], $ownerOnly);
$router->step('set_storage_ch', [ChannelController::class, 'setStorageChSave'], $ownerOnly);

// ادمین‌ها، نمایندگان، RBAC و ممیزی
$router->textKey('btn_admin_settings', [AdminsController::class, 'menu'], $ownerGate);
$router->callback('backadmin', [AdminsController::class, 'menuCb'], $ownerGate);
$router->callback('listadmin', [AdminsController::class, 'listAdmins'], $ownerGate);
$router->callback('addadmin', [AdminsController::class, 'addAsk'], $ownerGate);
$router->step('addadmin', [AdminsController::class, 'addSave'], $ownerGate);
$router->callback('deladmin', [AdminsController::class, 'deleteList'], $ownerGate);
$router->callback('deladmin|', [AdminsController::class, 'deleteConfirm'], $ownerGate);
$router->callback('yesdela|', [AdminsController::class, 'deleteYes'], $ownerGate);
$router->textKey('btn_resellers', [AdminsController::class, 'resellerMenu'], $ownerGate);
$router->callback('reseller_tog_ask', [AdminsController::class, 'resellerAsk'], $ownerGate);
$router->step('reseller_id', [AdminsController::class, 'resellerToggle'], $ownerGate);

$router->textKey('btn_audit_log', [RbacController::class, 'auditLogMenu'], $ownerGate);
$router->textKey('btn_rbac', [RbacController::class, 'rbacMenu'], $ownerGate);
$router->callback('rbac_sel|', [RbacController::class, 'rbacSelect'], $ownerGate);
$router->callback('rbac_tog|', [RbacController::class, 'rbacToggle'], $ownerGate);

// UTM و قفل رفرال
$router->textKey('btn_utm_links', [UtmController::class, 'utmMenu'], $permRoute('settings'));
$router->callback('utm_create', [UtmController::class, 'utmCreateAsk'], $permRoute('settings'));
$router->step('utm_source', [UtmController::class, 'utmCreateSave'], $permRoute('settings'));
$router->textKey('btn_lock_ref', [UtmController::class, 'refLockMenu'], $permRoute('locks'));
$router->callback('ref_lock_set', [UtmController::class, 'refLockAsk'], $permRoute('locks'));
$router->step('ref_lock_min', [UtmController::class, 'refLockSave'], $permRoute('locks'));
