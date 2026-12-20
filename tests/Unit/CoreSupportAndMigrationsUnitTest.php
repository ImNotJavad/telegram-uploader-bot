<?php
declare(strict_types=1);

use Uploderbot\Core\Env;
use Uploderbot\Core\Migrator;
use Uploderbot\Core\UserState;
use Uploderbot\Modules\Admin\PanelView;
use Uploderbot\Shared\Channel;
use Uploderbot\Shared\Lang;
use Uploderbot\Shared\TextHelper;
use Uploderbot\Shared\Validator;

echo "━━━ [Unit] ابزارهای پایه، Env، UserState، PanelView و Lang ━━━\n";

ok(
    Validator::isValidBundleCode('ABC123')
    && !Validator::isValidBundleCode('ab!@#')
    && Validator::normalizeChatTarget('123456789') === '-100123456789'
    && Validator::normalizeChatTarget('@MyChannel') === '@MyChannel'
    && Validator::normalizeChatTarget('bad id!') === null,
    'Validator کد بسته و آیدی چت را دقیق بررسی کرد'
);

ok(
    Channel::normalizeChannelId('@pubch') === '@pubch'
    && Channel::normalizeChannelId('123456') === '-100123456'
    && TextHelper::humanSize(1536) === '1.5 KB',
    'Channel::normalizeChannelId و TextHelper::humanSize خروجی صحیح دادند'
);

ok(
    Lang::t('lang_switched', 'fa') !== ''
    && str_contains(Lang::t('lang_switched', 'en'), 'English')
    && str_contains(Lang::t('tkt_created', 'fa', ['ID' => 42]), '#42'),
    'Lang فایل‌های زبان را از config/lang بارگذاری و جایگذاری کرد'
);

$stateJson = UserState::encode(['code' => 'ABC123', 'until' => 1700000000]);
$parsedJson = UserState::parseSeenWait($stateJson);
$parsedLegacy = UserState::parseSeenWait('ABC123|1700000000');
ok(
    $parsedJson['code'] === 'ABC123' && $parsedJson['until'] === 1700000000
    && $parsedLegacy['code'] === 'ABC123' && $parsedLegacy['until'] === 1700000000,
    'UserState ساختارهای JSON و فرمت قدیمی را صحیح خواند'
);

$tmpDir = UPLODERBOT_ROOT . '/storage/tmp';
if (!is_dir($tmpDir)) {
    @mkdir($tmpDir, 0755, true);
}
$envTmp = $tmpDir . '/unit_test_env_' . getmypid() . '.env';
file_put_contents($envTmp, "UNIT_STR=\"vps-clean\"\nUNIT_BOOL=yes\nUNIT_INT=6381\n");
Env::reset();
Env::loadFile($envTmp);
@unlink($envTmp);
ok(
    Env::get('UNIT_STR') === 'vps-clean' && Env::bool('UNIT_BOOL') === true && Env::int('UNIT_INT') === 6381,
    'Env فایل محیطی را بدون وابستگی خارجی پارس کرد'
);
Env::reset();

$ownerHome = json_decode(PanelView::homeKeyboard(true), true);
$subHome = json_decode(PanelView::homeKeyboard(false), true);
$ownerButtons = array_merge(...array_map(static fn ($r) => array_column($r, 'text'), $ownerHome['keyboard'] ?? []));
$subButtons = array_merge(...array_map(static fn ($r) => array_column($r, 'text'), $subHome['keyboard'] ?? []));
ok(
    count($ownerButtons) === 9 && count($subButtons) === 7
    && !in_array('📢 ارسال همگانی', $subButtons, true)
    && !in_array('👥 ادمین‌ها', $subButtons, true),
    'PanelView ساختار دکمه‌های owner و subadmin را تفکیک کرد'
);

$migs = Migrator::loadDirectory(UPLODERBOT_ROOT . '/database/migrations');
ok(count($migs) >= 13 && isset($migs[1], $migs[13]), 'Migrator::loadDirectory تمام ۱۳ مایگریشن شماره‌دار را بارگذاری کرد');
