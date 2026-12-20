<?php
declare(strict_types=1);

/**
 * ممیزی کامل پوشش مسیرها، هندلرها، DI Container و یکپارچگی callback/step — uploderbot
 */

require __DIR__ . '/Bootstrap/Harness.php';

$app = harness_boot();
$router = $app->router();

$missing = [];

// ۱) تضمین تنبل‌بودن بوت: صفر Reflection و عدم بارگذاری زودهنگام jdf.php در زمان راه‌اندازی
if ($router->reflectionCacheSize() !== 0) {
    $missing[] = 'boot: expected 0 eager reflections, got ' . $router->reflectionCacheSize();
}
if (\Uploderbot\Shared\Jalali::isLoaded()) {
    $missing[] = 'boot: Jalali helper should remain lazy-loaded on boot';
}

$ref = new ReflectionObject($router);
$texts     = $ref->getProperty('texts')->getValue($router);
$callbacks = $ref->getProperty('callbacks')->getValue($router);
$steps     = $ref->getProperty('steps')->getValue($router);
$inlines   = $ref->getProperty('inlines')->getValue($router);
$commands  = $ref->getProperty('commands')->getValue($router);

$c = require __DIR__ . '/config.test.php';

// ۲) بررسی دکمه‌های کاربری، پنل و اسکیمای تنظیمات
foreach ($c['user_buttons'] as $row) {
    foreach ($row as $btn) {
        if (!isset($texts[trim($btn)])) {
            $missing[] = "text: {$btn}";
        }
    }
}

foreach (\Uploderbot\Modules\Admin\PanelView::HOME_ROWS as $row) {
    foreach ($row as $btn) {
        if (!isset($texts[trim($btn)])) {
            $missing[] = "text: {$btn}";
        }
    }
}

foreach (\Uploderbot\Modules\Admin\PanelView::PAGES as $pageKey => $page) {
    foreach ($page['rows'] as $row) {
        foreach ($row as $btn) {
            if (!isset($texts[trim($btn)])) {
                $missing[] = "text: {$pageKey}/{$btn}";
            }
        }
    }
}

if (!isset($texts[\Uploderbot\Modules\Admin\PanelView::BACK_LABEL])) {
    $missing[] = 'text: ' . \Uploderbot\Modules\Admin\PanelView::BACK_LABEL;
}

$extraTexts = [
    'اتمام اپلود',
    '✅ مشاهده کردم',
    '📝 تنظیم متن استارت', '🔖 تنظیم متن کپشن',
    '📝 تنظیم متن دریافت فایل', '🔖 تنظیم متن لفت', '🔕 تنظیم متن خاموشی',
    '🔖 دریافت چنل رسانه', '➕ تنظیم چنل رسانه', '➖ حذف چنل رسانه',
    '✅ فعال کردن تبلیغ', '❌ غیر فعال کردن', '🗑 حذف تبلیغ', '📝 تنظیم بنر',
];
foreach ($extraTexts as $btn) {
    if (!isset($texts[trim($btn)])) {
        $missing[] = "text: {$btn}";
    }
}

$schema = require UPLODERBOT_ROOT . '/config/settings-schema.php';
$schemaCbs = [];
foreach ($schema as $sKey => $entry) {
    if (!is_array($entry)) {
        continue;
    }
    foreach (['toggle_cb', 'inc_cb', 'dec_cb', 'cycle_cb'] as $cbField) {
        if (!empty($entry[$cbField])) {
            $cbVal = (string)$entry[$cbField];
            $schemaCbs[] = $cbVal;
            if (!isset($callbacks[$cbVal])) {
                $missing[] = "schema callback ({$sKey}.{$cbField}): {$cbVal}";
            }
        }
    }
    if (!empty($entry['toggle_text'])) {
        $tVal = trim((string)$entry['toggle_text']);
        if (!isset($texts[$tVal])) {
            $missing[] = "schema toggle_text ({$sKey}): {$tVal}";
        }
    }
    if (!empty($entry['button'])) {
        $bVal = trim((string)$entry['button']);
        if (!isset($texts[$bVal])) {
            $missing[] = "schema button ({$sKey}): {$bVal}";
        }
    }
}

// ۲.۵) بررسی تطابق ۱:۱ فایل‌های زبان (fa/en) و ثبت دوزبانه دکمه‌های پنل و اسکیما
$faKeys = \Uploderbot\Shared\Lang::keys('fa');
$enKeys = \Uploderbot\Shared\Lang::keys('en');
foreach (array_diff($faKeys, $enKeys) as $k) {
    $missing[] = "lang missing in en.php: {$k}";
}
foreach (array_diff($enKeys, $faKeys) as $k) {
    $missing[] = "lang missing in fa.php: {$k}";
}
foreach (['fa', 'en'] as $checkLang) {
    foreach (\Uploderbot\Modules\Admin\PanelView::allLabels($checkLang) as $lbl) {
        if (!isset($texts[trim($lbl)])) {
            $missing[] = "text ({$checkLang}): {$lbl}";
        }
    }
    foreach (['btn_back', 'btn_finish_upload', 'btn_seen_confirm', 'btn_top_downloads', 'btn_favorites', 'btn_history', 'btn_categories', 'btn_language', 'btn_contact', 'btn_support_menu', 'btn_pub_upload', 'btn_my_files', 'btn_enter_panel', 'btn_exit_panel'] as $btnKey) {
        $lbl = \Uploderbot\Shared\Lang::t($btnKey, $checkLang);
        if (!isset($texts[trim($lbl)])) {
            $missing[] = "text ({$checkLang}/{$btnKey}): {$lbl}";
        }
    }
}

$cbLiterals = [
    'noop',
    'join|', 'like|', 'dislike|', 'fav|', 'tag|', 'lang|',
    'send|', 'password|', 'thumb|', 'thumbdel|', 'delpass|',
    'editcap|', 'setexp|',
    'takdelete', 'alldelete', 'delsure', 'nos',
    'backch', 'listch', 'addchbefor', 'templock', 'addchlock', 'privetchannel',
    'addtimedlock', 'addmemberlock', 'delchlock',
    'delchannel|', 'yesdelchannel|',
    'delmode', 'deladd', 'deldel',
    'spamtoggle', 'spamadd', 'spamdel',
    'toptoggle', 'topadd', 'topdel',
    'listadmin', 'addadmin', 'deladmin', 'deladmin|', 'yesdela|', 'backadmin',
    'reseller_tog_ask', 'rbac_sel|', 'rbac_tog|',
    'utm_create', 'ref_lock_set',
    'bc_target|',
    'bitem_up|', 'bitem_down|', 'bitem_del|', 'bitem_add|', 'btag_add|', 'sched_ch_ask', 'cancel_confirm',
    'set_log_group', 'set_storage_ch',
    'tkt_new|', 'report|', 'tkt_my', 'tkt_view|', 'tkt_ureply|', 'tkt_close|', 'tkt_reply|',
    'pub_toggle', 'mod_toggle', 'quota_add', 'quota_dec', 'mod_ok|', 'mod_no|', 'vip_add_ask',
    'liketoggle',
    'seentoggle', 'seenchset', 'seentimeadd', 'seentimedel',
    'contacttoggle', 'pmuser', 'reply|',
    'adpos', 'inlinetoggle',
    'stats_win|', 'stats_custom', 'ulist|', 'uexport|', 'bc_seg|',
    'setslug|', 'advsend|', 'advbtn|', 'advautodel|', 'advgo|', 'advsched|',
];
foreach ($cbLiterals as $l) {
    if (!isset($callbacks[$l])) {
        $missing[] = "callback: {$l}";
    }
}

$stepLiterals = [
    'getfilepass', 'seenwait', 'contact',
    'block|', 'text|',
    'uplode', 'uplode1', 'uplodegroup', 'getgroup', 'bulkuplode',
    'stats_custom_win', 'bc_seg_msg',
    'setslug|', 'advbtn_in|', 'advsched_in|',
    'pass|', 'thumb|',
    'delfile', 'info', 'editcap|', 'setexp|',
    'setpass', 'setpass2', 'maxdl', 'maxdl2',
    'edit_bundle_code', 'bitem_add_file', 'btag_add_name', 'sched_ch_post',
    'setch', 'delch',
    'addchlock', 'privetchannel', 'timedch', 'timedhrs', 'memberch', 'membercnt',
    'sendall_', 'setbanner', 'addadmin', 'reseller_id',
    'utm_source', 'ref_lock_min',
    'set_log_group', 'set_storage_ch',
    'tkt_msg|', 'tkt_ureply|', 'tkt_areply|',
    'pub_uplode', 'vip_set',
    'seench', 'pmid', 'pmtext',
];
foreach ($stepLiterals as $l) {
    if (!isset($steps[$l])) {
        $missing[] = "step: {$l}";
    }
}

foreach (['/start', '/lang', '/panel', '/health', '/backup', '/inline', '/ping', '/del'] as $cmd) {
    if (!isset($commands[$cmd])) {
        $missing[] = "command: {$cmd}";
    }
}
if ($inlines === []) {
    $missing[] = 'inline: handler missing';
}

// ۳) بررسی سلامت تمام هندلرهای روتر ([Class, method], closure, regex, DI)
$routeCount = 0;
foreach ($router->allRouteEntries() as $entry) {
    $routeCount++;
    $handler = $entry['handler'];
    $label = $entry['group'] . ':' . $entry['key'];
    if (is_array($handler)) {
        [$class, $method] = $handler;
        if (!is_string($class) || !is_string($method) || !class_exists($class)) {
            $missing[] = "route class missing ({$label})";
            continue;
        }
        if (!method_exists($class, $method)) {
            $missing[] = "route method missing ({$label}): {$class}::{$method}";
            continue;
        }
        $rm = new ReflectionMethod($class, $method);
        if (!$rm->isPublic() || $rm->isAbstract()) {
            $missing[] = "route method not public ({$label}): {$class}::{$method}";
            continue;
        }
        try {
            $app->make($class);
        } catch (Throwable $e) {
            $missing[] = "route DI failed ({$label}): {$class} -> " . $e->getMessage();
        }
        $router->resolveExpectsApp($handler);
    } elseif (!is_callable($handler)) {
        $missing[] = "route handler not callable ({$label})";
    }

    if ($entry['group'] === 'pattern' && @preg_match($entry['key'], '') === false) {
        $missing[] = "invalid route regex ({$label})";
    }
}

// ۴) بررسی هندلرهای صف کارها (JobQueue)
foreach ($app->jobs()->registeredHandlers() as $jobType => $handler) {
    if (is_array($handler)) {
        [$class, $method] = $handler;
        if (!class_exists($class) || !method_exists($class, $method)) {
            $missing[] = "job handler missing ({$jobType}): {$class}::{$method}";
            continue;
        }
        $rm = new ReflectionMethod($class, $method);
        if (!$rm->isPublic()) {
            $missing[] = "job handler not public ({$jobType}): {$class}::{$method}";
        }
    } elseif (!is_callable($handler)) {
        $missing[] = "job handler not callable ({$jobType})";
    }
}

// ۵) ممیزی روبه‌جلو و معکوس: کشف callback/step بی‌هندلر در کد و مسیرهای یتیم در روتر
$matchesRoute = static function (string $val, array $registeredKeys): bool {
    if (isset($registeredKeys[$val])) {
        return true;
    }
    foreach (array_keys($registeredKeys) as $routeKey) {
        if ($routeKey !== '' && str_starts_with($val, (string)$routeKey)) {
            return true;
        }
    }
    return false;
};

$allSrcCode = '';
$srcIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(UPLODERBOT_ROOT . '/src', FilesystemIterator::SKIP_DOTS));
foreach ($srcIt as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $code = (string)file_get_contents($file->getPathname());
    $allSrcCode .= $code . "\n";
    $relPath = str_replace('\\', '/', substr($file->getPathname(), strlen(UPLODERBOT_ROOT) + 1));

    if (preg_match_all('/[\'"]callback_data[\'"]\s*=>\s*([\'"])([^\'"$]+)(?:\$|\1)/', $code, $m)) {
        foreach ($m[2] as $rawCb) {
            if (str_contains($rawCb, '{')) {
                $rawCb = substr($rawCb, 0, (int)strpos($rawCb, '{'));
            }
            if (!$matchesRoute($rawCb, $callbacks)) {
                $missing[] = "unhandled callback_data in {$relPath}: {$rawCb}";
            }
        }
    }

    if (preg_match_all('/->set(?:Step|State)\(\s*([\'"])([^\'"$]+)(?:\$|\1)/', $code, $m)) {
        foreach ($m[2] as $rawStep) {
            if (str_contains($rawStep, '{')) {
                $rawStep = substr($rawStep, 0, (int)strpos($rawStep, '{'));
            }
            if ($rawStep === 'none') {
                continue;
            }
            if (!$matchesRoute($rawStep, $steps)) {
                $missing[] = "unhandled step in {$relPath}: {$rawStep}";
            }
        }
    }
}

$schemaCode = (string)file_get_contents(UPLODERBOT_ROOT . '/config/settings-schema.php');
$cbSet = array_flip($cbLiterals);
foreach (array_keys($callbacks) as $cbKey) {
    $needle = rtrim((string)$cbKey, '|');
    if (!isset($cbSet[$cbKey]) && !in_array($cbKey, $schemaCbs, true)) {
        $missing[] = "unlisted callback in check.php: {$cbKey}";
    }
    if (!str_contains($allSrcCode, $needle) && !str_contains($schemaCode, $needle)) {
        $missing[] = "orphan callback route: {$cbKey}";
    }
}

$stepSet = array_flip($stepLiterals);
foreach (array_keys($steps) as $stepKey) {
    $needle = rtrim((string)$stepKey, '|');
    if (!isset($stepSet[$stepKey])) {
        $missing[] = "unlisted step in check.php: {$stepKey}";
    }
    if (!str_contains($allSrcCode, $needle)) {
        $missing[] = "orphan step route: {$stepKey}";
    }
}

if ($missing === []) {
    echo '✅ ممیزی کامل مسیرها و هندلرها پاس شد ('
        . count($texts) . ' متن، '
        . count($callbacks) . ' callback، '
        . count($steps) . ' step، '
        . count($commands) . " فرمان + {$routeCount} مسیر DI بررسی شد)\n";
    exit(0);
}

echo "❌ خطاهای ممیزی مسیرها/هندلرها:\n" . implode("\n", $missing) . "\n";
exit(1);
