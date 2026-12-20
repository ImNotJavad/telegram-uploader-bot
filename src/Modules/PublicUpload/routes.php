<?php
declare(strict_types=1);

/**
 * مسیرهای آپلود عمومی کاربران، صف تایید مدیریت و VIP (دوزبانه FA + EN)
 *
 * @var Uploderbot\Core\Router  $router
 * @var array<string, mixed>    $ownerGate
 * @var callable(string): array $permRoute
 */

use Uploderbot\Modules\PublicUpload\ModerationController;
use Uploderbot\Modules\PublicUpload\PublicUploadController;

$router->textKey('btn_pub_upload', [PublicUploadController::class, 'start']);
$router->textKey('btn_my_files', [PublicUploadController::class, 'myFiles']);
$router->step('pub_uplode', [PublicUploadController::class, 'receive']);

$router->textKey('btn_pub_settings', [ModerationController::class, 'settingsMenu'], $ownerGate);
$router->callback('pub_toggle', [ModerationController::class, 'togglePublicUpload'], $ownerGate);
$router->callback('mod_toggle', [ModerationController::class, 'toggleModeration'], $ownerGate);
$router->callback('quota_add', [ModerationController::class, 'quotaAdjust'], $ownerGate);
$router->callback('quota_dec', [ModerationController::class, 'quotaAdjust'], $ownerGate);
$router->callback('mod_ok|', [ModerationController::class, 'moderateApprove'], $permRoute('media'));
$router->callback('mod_no|', [ModerationController::class, 'moderateReject'], $permRoute('media'));

$router->textKey('btn_vip', [ModerationController::class, 'vipMenu'], $ownerGate);
$router->callback('vip_add_ask', [ModerationController::class, 'vipAddAsk'], $ownerGate);
$router->step('vip_set', [ModerationController::class, 'vipAddSave'], $ownerGate);
