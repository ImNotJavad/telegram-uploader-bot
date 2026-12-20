<?php
declare(strict_types=1);

/**
 * مسیرهای مدیریت رسانه‌ها، اسلاگ و ویرایشگر بسته‌ها (دوزبانه FA + EN)
 *
 * @var Uploderbot\Core\Router  $router
 * @var array<string, mixed>    $adminOnly
 * @var callable(string): array $permRoute
 */

use Uploderbot\Modules\Media\BundleEditorController;
use Uploderbot\Modules\Media\MediaController;

$mediaPerm = $permRoute('media');
$channelPerm = $permRoute('channel');

$router->textKey('btn_delete_media', [MediaController::class, 'deleteMenu'], $mediaPerm);
$router->callback('takdelete', [MediaController::class, 'deleteSingleAsk'], $mediaPerm);
$router->callback('alldelete', [MediaController::class, 'deleteAllAsk'], $mediaPerm);
$router->callback('delsure', [MediaController::class, 'deleteAllYes'], $mediaPerm);
$router->callback('nos', [MediaController::class, 'cancelConfirm'], $mediaPerm);
$router->step('delfile', [MediaController::class, 'deleteByCode'], $mediaPerm);
$router->command('/del', [MediaController::class, 'delCommand'], $mediaPerm);

$router->textKey('btn_media_info', [MediaController::class, 'infoAsk'], $mediaPerm);
$router->step('info', [MediaController::class, 'infoShow'], $mediaPerm);
$router->callback('setslug|', [MediaController::class, 'setSlugAsk'], $mediaPerm);
$router->step('setslug|', [MediaController::class, 'setSlugSave'], $mediaPerm);
$router->callback('editcap|', [MediaController::class, 'editCaptionAsk'], $mediaPerm);
$router->step('editcap|', [MediaController::class, 'editCaptionSave'], $mediaPerm);
$router->callback('setexp|', [MediaController::class, 'setExpiryAsk'], $mediaPerm);
$router->step('setexp|', [MediaController::class, 'setExpirySave'], $mediaPerm);
$router->textKey('btn_list_media', [MediaController::class, 'listMedia'], $mediaPerm);

$router->textKey('btn_set_password', [MediaController::class, 'passwordAsk'], $mediaPerm);
$router->step('setpass', [MediaController::class, 'passwordCode'], $mediaPerm);
$router->step('setpass2', [MediaController::class, 'passwordSave'], $mediaPerm);
$router->textKey('btn_max_dl', [MediaController::class, 'maxdlAsk'], $mediaPerm);
$router->step('maxdl', [MediaController::class, 'maxdlCode'], $mediaPerm);
$router->step('maxdl2', [MediaController::class, 'maxdlSave'], $mediaPerm);

$router->textKey('btn_edit_bundle', [BundleEditorController::class, 'editBundleAsk'], $mediaPerm);
$router->step('edit_bundle_code', [BundleEditorController::class, 'editBundleShow'], $mediaPerm);
$router->callback('bitem_up|', [BundleEditorController::class, 'bundleItemAction'], $mediaPerm);
$router->callback('bitem_down|', [BundleEditorController::class, 'bundleItemAction'], $mediaPerm);
$router->callback('bitem_del|', [BundleEditorController::class, 'bundleItemAction'], $mediaPerm);
$router->callback('bitem_add|', [BundleEditorController::class, 'bundleItemAddAsk'], $mediaPerm);
$router->step('bitem_add_file', [BundleEditorController::class, 'bundleItemAddSave'], $mediaPerm);
$router->callback('btag_add|', [BundleEditorController::class, 'bundleTagAddAsk'], $mediaPerm);
$router->step('btag_add_name', [BundleEditorController::class, 'bundleTagAddSave'], $mediaPerm);

$router->callback('sched_ch_ask', [BundleEditorController::class, 'schedChannelAsk'], $channelPerm);
$router->step('sched_ch_post', [BundleEditorController::class, 'schedChannelSave'], $channelPerm);
$router->callback('cancel_confirm', [BundleEditorController::class, 'cancelConfirm'], $adminOnly);
