<?php
declare(strict_types=1);

/**
 * رانر یکپارچه تست‌های آفلاین (Unit + Feature) — uploderbot
 *
 * اجرا:
 *   php -d extension=pdo_sqlite tests/suite.php --reset
 *   php -d extension=pdo_sqlite tests/suite.php --unit-only
 */

require __DIR__ . '/Bootstrap/Harness.php';

$reset    = in_array('--reset', $argv, true);
$unitOnly = in_array('--unit-only', $argv, true);

if ($reset) {
    harness_reset();
    echo "🧹 دیتابیس تست بازسازی شد\n";
}

$app = harness_boot();
$pass = 0;
$fail = 0;
$OWNER = 1000;
$USER  = 2000;

foreach (glob(__DIR__ . '/Unit/*Test.php') ?: [] as $unitFile) {
    require $unitFile;
}

if (!$unitOnly) {
    $featureFiles = glob(__DIR__ . '/Feature/*Test.php') ?: [];
    sort($featureFiles);
    foreach ($featureFiles as $featureFile) {
        require $featureFile;
    }
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "نتیجه: {$pass} پاس / {$fail} شکست\n";
exit($fail > 0 ? 1 : 0);
