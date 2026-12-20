<?php
declare(strict_types=1);

/**
 * مسیرهای آپلود تکی، گروهی، دسته‌جمعی، فوری و پست‌ساز پیشرفته کانال (دوزبانه FA + EN)
 *
 * @var Uploderbot\Core\Router  $router
 * @var callable(string): array $permRoute
 */

use Uploderbot\Core\App;
use Uploderbot\Core\Context;
use Uploderbot\Modules\Admin\FeatureService;
use Uploderbot\Modules\Upload\BatchUploadController;
use Uploderbot\Modules\Upload\ChannelComposerController;
use Uploderbot\Modules\Upload\SingleUploadController;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\MediaDetect;

$mediaPerm = $permRoute('media');
$channelPerm = $permRoute('channel');

$router->textKey('btn_upload_single', [SingleUploadController::class, 'uploadStart'], $mediaPerm);
$router->step('uplode', [SingleUploadController::class, 'uploadMedia'], $mediaPerm);
$router->step('uplode1', [SingleUploadController::class, 'uploadCaption'], $mediaPerm);

$router->textKey('btn_upload_group', [BatchUploadController::class, 'groupStart'], $mediaPerm);
$router->step('uplodegroup', [BatchUploadController::class, 'groupCaption'], $mediaPerm);
$router->step('getgroup', [BatchUploadController::class, 'groupMedia'], $mediaPerm);
$router->textKey('btn_finish_upload', [BatchUploadController::class, 'groupFinish'], $mediaPerm);
$router->textKey('btn_upload_bulk', [BatchUploadController::class, 'bulkStart'], $mediaPerm);
$router->step('bulkuplode', [BatchUploadController::class, 'bulkReceive'], $mediaPerm);

$router->callback('send|', [ChannelComposerController::class, 'sendToChannel'], $channelPerm);
$router->callback('advsend|', [ChannelComposerController::class, 'advSendMenu'], $channelPerm);
$router->callback('advbtn|', [ChannelComposerController::class, 'advSendBtnAsk'], $channelPerm);
$router->step('advbtn_in|', [ChannelComposerController::class, 'advSendBtnSave'], $channelPerm);
$router->callback('advautodel|', [ChannelComposerController::class, 'advSendAutoDel'], $channelPerm);
$router->callback('advgo|', [ChannelComposerController::class, 'advSendPublish'], $channelPerm);
$router->callback('advsched|', [ChannelComposerController::class, 'advSendSchedAsk'], $channelPerm);
$router->step('advsched_in|', [ChannelComposerController::class, 'advSendSchedSave'], $channelPerm);

$router->callback('password|', [ChannelComposerController::class, 'passwordAsk'], $mediaPerm);
$router->callback('thumb|', [ChannelComposerController::class, 'thumbAsk'], $mediaPerm);
$router->callback('thumbdel|', [ChannelComposerController::class, 'thumbDelete'], $mediaPerm);
$router->callback('delpass|', [ChannelComposerController::class, 'passwordDelete'], $mediaPerm);
$router->step('pass|', [ChannelComposerController::class, 'passwordSet'], $mediaPerm);
$router->step('thumb|', [ChannelComposerController::class, 'thumbSet'], $mediaPerm);

$router->fallback(static function (App $a, Context $c): void {
    $lang = $c->lang();
    if ($c->isCallback()) {
        $a->api()->answerCallback($c->callbackId(), Lang::t('callback_expired', $lang), true);
        return;
    }
    if ($c->isAdmin && $c->step() === '' && $c->message() !== null && MediaDetect::detect($c->message()) !== null) {
        /** @var FeatureService $features */
        $features = $a->make(FeatureService::class);
        if (!$features->hasPermission($c->fromId(), 'media', $c->isOwner)) {
            $a->api()->sendText(Lang::t('perm_denied', $lang), null, null, $c->chatId());
            return;
        }
        $a->make(SingleUploadController::class)->instantAdminUpload($c);
    }
});
