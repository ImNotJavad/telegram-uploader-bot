@echo off
setlocal EnableExtensions
chcp 65001 >nul
title uploderbot - live test

rem ---------------------------------------------------------------------------
rem uploderbot - local live-test launcher (Windows, PHP CLI)
rem
rem Runs the bot against the real Telegram API with a local SQLite database.
rem Everything this launcher prints is plain ASCII on purpose, because cmd.exe
rem cannot render Persian text reliably. Messages written by the PHP scripts
rem keep their own wording.
rem
rem Design notes (batch is fragile; these rules keep it predictable):
rem   - no "call script.bat :label" inside for /f: on current Windows builds
rem     the label is ignored and the script restarts from the top, which used
rem     to create an infinite process chain;
rem   - PHP output is never captured into variables. Values travel to PHP
rem     through environment variables, and .env.live is parsed with pure batch;
rem   - the bot token is never printed and never lands on a command line;
rem   - HTTPS certificate verification is never disabled. When php.ini has no
rem     curl.cainfo, the launcher injects deploy\cacert.pem with -d options.
rem
rem Usage    : live-test.bat [start, reset, clear-webhook, diag, logs, config, test, help]
rem Exit code: 0 = success, 1 = failure, 2 = usage error or webhook conflict
rem
rem Environment overrides:
rem   PHP_BIN            path to php.exe (default: PATH, then C:\ProgramLang\php\php.exe)
rem   UPLODERBOT_CAINFO  PEM bundle used to verify HTTPS connections
rem                      (default: deploy\cacert.pem next to this script,
rem                      applied only when php.ini has no curl.cainfo)
rem ---------------------------------------------------------------------------

set "ENV_FILE=.env.live"
set "UPLODERBOT_ENV=.env.live"
set "LIVE_DB=storage\db\live.sqlite"
set "DEFAULT_KEY=live-local-key"
set "MIN_PHP=8.4"

set "CA_FILE=%~dp0deploy\cacert.pem"
if defined UPLODERBOT_CAINFO for %%F in ("%UPLODERBOT_CAINFO%") do set "CA_FILE=%%~fF"

cd /d "%~dp0"
set "PHP_FLAGS="
set "CMD=%~1"

if /i "%CMD%"=="help" goto :usage
if /i "%CMD%"=="/?" goto :usage
if /i "%CMD%"=="-h" goto :usage
if /i "%CMD%"=="--help" goto :usage

call :find_php

if not defined CMD goto :menu
if /i "%CMD%"=="start" goto :start_live
if /i "%CMD%"=="reset" goto :reset_live
if /i "%CMD%"=="clear-webhook" goto :clear_and_start
if /i "%CMD%"=="diag" goto :diag
if /i "%CMD%"=="logs" goto :view_logs
if /i "%CMD%"=="config" goto :configure
if /i "%CMD%"=="test" goto :offline_test
echo [ERROR] Unknown command: %CMD%
echo(
call :print_usage
exit /b 2


rem ============================== interactive ===============================

:menu
cls
set "CFG_LABEL=not configured"
if exist "%ENV_FILE%" set "CFG_LABEL=%ENV_FILE%"
echo(
echo   ==================================================================
echo    uploderbot - live test console
echo    database: %LIVE_DB%   config: %CFG_LABEL%
echo   ==================================================================
echo(
echo     [1] Start bot          long-polling + job queue
echo     [2] Reset database     delete %LIVE_DB%, recreate it and start
echo     [3] Diagnostics        Telegram API, proxy and webhook status
echo     [4] Error log          last 40 lines of storage\logs\error-*.log
echo     [5] Configure          token, owner id and proxy (%ENV_FILE%)
echo     [6] Offline tests      regression suite, no network needed
echo     [7] Clear webhook      delete the webhook on Telegram, then start
echo     [0] Exit
echo(
set "CHOICE="
set /p "CHOICE=Select an option [1]: "
if not defined CHOICE set "CHOICE=1"
if "%CHOICE%"=="1" goto :start_live
if "%CHOICE%"=="2" goto :reset_live
if "%CHOICE%"=="3" goto :diag
if "%CHOICE%"=="4" goto :view_logs
if "%CHOICE%"=="5" goto :configure
if "%CHOICE%"=="6" goto :offline_test
if "%CHOICE%"=="7" goto :clear_and_start
if "%CHOICE%"=="0" exit /b 0
echo(
echo [WARN] Invalid choice.
pause
goto :menu


rem ================================ commands ================================

:start_live
call :preflight
if errorlevel 1 exit /b 1
call :ensure_db
if errorlevel 1 exit /b 1
echo(
echo [INFO] Starting the bot. Press Ctrl+C to stop.
echo        If cmd asks "Terminate batch job (Y/N)?", answer Y.
echo(
"%PHP_BIN%" %PHP_FLAGS% bin\poll.php --with-jobs
goto :bot_stopped

:clear_and_start
call :preflight
if errorlevel 1 exit /b 1
call :ensure_db
if errorlevel 1 exit /b 1
echo(
echo [INFO] Deleting the webhook on Telegram, then starting the bot.
echo(
"%PHP_BIN%" %PHP_FLAGS% bin\poll.php --with-jobs --clear-webhook
goto :bot_stopped

:bot_stopped
set "RC=%ERRORLEVEL%"
rem -1073741510 (0xC000013A) is how a process ends after Ctrl+C on Windows.
if "%RC%"=="-1073741510" goto :bot_stopped_by_user
if "%RC%"=="3221225786" goto :bot_stopped_by_user
if "%RC%"=="2" goto :webhook_active
if "%RC%"=="0" goto :bot_stopped_cleanly
echo(
echo [FAIL] The bot exited with code %RC%. Inspect the error log with "live-test.bat logs".
goto :fail_exit

:bot_stopped_cleanly
echo(
echo [INFO] Bot stopped.
goto :after_run

:bot_stopped_by_user
echo(
echo [INFO] Bot stopped by user.
goto :after_run

:webhook_active
if defined CMD goto :webhook_active_cli
echo(
set "ANS="
set /p "ANS=A webhook is active on Telegram. Delete it and start polling now? [y/N]: "
if /i "%ANS%"=="y" goto :clear_and_start
goto :menu

:webhook_active_cli
echo(
echo [FAIL] A webhook is active on Telegram, so polling was refused.
echo        Run "live-test.bat clear-webhook" to delete it, then start again.
exit /b 2

:after_run
if defined CMD exit /b 0
pause
goto :menu

:reset_live
if defined CMD goto :reset_confirmed
echo(
echo This deletes the live test database (%LIVE_DB%) together with all test data in it.
set "ANS="
set /p "ANS=Continue? [y/N]: "
if /i "%ANS%"=="y" goto :reset_confirmed
goto :menu

:reset_confirmed
call :preflight
if errorlevel 1 exit /b 1
if not exist "%LIVE_DB%" goto :reset_recreate
echo [INFO] Deleting %LIVE_DB%
del /f /q "%LIVE_DB%" 2>nul
del /f /q "%LIVE_DB%-wal" 2>nul
del /f /q "%LIVE_DB%-shm" 2>nul
if not exist "%LIVE_DB%" goto :reset_deleted
echo [FAIL] %LIVE_DB% is in use. Stop the running bot and try again.
goto :fail_exit

:reset_deleted
echo [ OK ] Old database removed

:reset_recreate
call :ensure_db
if errorlevel 1 exit /b 1
echo(
echo [INFO] Starting the bot. Press Ctrl+C to stop.
echo        If cmd asks "Terminate batch job (Y/N)?", answer Y.
echo(
"%PHP_BIN%" %PHP_FLAGS% bin\poll.php --with-jobs
goto :bot_stopped

:diag
call :preflight
if errorlevel 1 exit /b 1
call :ensure_db
if errorlevel 1 exit /b 1
echo(
"%PHP_BIN%" %PHP_FLAGS% bin\poll.php --diag
set "RC=%ERRORLEVEL%"
echo(
if not "%RC%"=="0" echo [FAIL] Diagnostics reported a problem (exit code %RC%).
if defined CMD exit /b %RC%
pause
goto :menu

:view_logs
echo(
"%PHP_BIN%" %PHP_FLAGS% -r "$files = glob('storage/logs/error-*.log'); if (!$files) { echo 'No error log has been written yet.', PHP_EOL; exit(0); } rsort($files); $lines = (array)file($files[0]); echo 'Newest log: ', $files[0], ' (', count($lines), ' lines), showing the last 40', PHP_EOL, str_repeat('-', 70), PHP_EOL; echo rtrim(implode('', array_slice($lines, -40))), PHP_EOL;"
if defined CMD exit /b 0
pause
goto :menu

:offline_test
rem The suite must not see the live configuration, so UPLODERBOT_ENV is
rem removed for the duration of the run.
set "SAVED_ENV=%UPLODERBOT_ENV%"
set "UPLODERBOT_ENV="
"%PHP_BIN%" -r "exit(extension_loaded('pdo_sqlite') ? 0 : 1);"
if errorlevel 1 set "PHP_FLAGS=%PHP_FLAGS% -d extension=pdo_sqlite"
echo [INFO] Running the offline regression suite (no network needed)
"%PHP_BIN%" %PHP_FLAGS% tests\suite.php --reset
set "RC1=%ERRORLEVEL%"
"%PHP_BIN%" %PHP_FLAGS% tests\check.php
set "RC2=%ERRORLEVEL%"
set "UPLODERBOT_ENV=%SAVED_ENV%"
echo(
if "%RC1%"=="0" if "%RC2%"=="0" echo [ OK ] Offline tests passed
if not "%RC1%"=="0" echo [FAIL] Regression tests failed (exit code %RC1%)
if not "%RC2%"=="0" echo [FAIL] Route coverage check failed (exit code %RC2%)
if defined CMD if not "%RC1%"=="0" exit /b %RC1%
if defined CMD if not "%RC2%"=="0" exit /b %RC2%
if not "%RC1%"=="0" goto :fail_exit
if not "%RC2%"=="0" goto :fail_exit
if defined CMD exit /b 0
pause
goto :menu


rem =============================== configuration ============================

:configure
echo(
echo --- Configure live test: %ENV_FILE% ---
echo   BOT_TOKEN   Bot token from @BotFather
echo   BOT_OWNER   Numeric Telegram user id of the owner (for example from @userinfobot)
echo   BOT_PROXY   Optional, for example http://127.0.0.1:7890 or socks5h://127.0.0.1:2080
echo               Leave empty for a direct connection; type none to remove an existing proxy.
echo   Press Enter to keep the current value.
echo(
set "CFG_HASTOKEN=0"
set "CFG_OWNER="
set "CFG_PROXY="
set "LIVE_TOKEN="
set "LIVE_OWNER="
set "LIVE_PROXY="
if exist "%ENV_FILE%" call :read_env_file

:ask_token
set "CURRENT=not set"
if "%CFG_HASTOKEN%"=="1" set "CURRENT=already set, kept"
set /p "LIVE_TOKEN=BOT_TOKEN [%CURRENT%]: "
if not defined LIVE_TOKEN if "%CFG_HASTOKEN%"=="1" goto :ask_owner
if not defined LIVE_TOKEN goto :token_missing
"%PHP_BIN%" -r "exit(preg_match('/^[0-9]+:[A-Za-z0-9_-]{20,}$/', trim((string)getenv('LIVE_TOKEN'))) === 1 ? 0 : 1);"
if not errorlevel 1 goto :ask_owner
set "LIVE_TOKEN="
echo [WARN] That does not look like a bot token. Expected format: 123456789:AA...
goto :ask_token

:token_missing
echo [WARN] BOT_TOKEN cannot be empty.
goto :ask_token

:ask_owner
set "CURRENT=not set"
if defined CFG_OWNER set "CURRENT=%CFG_OWNER%"
set /p "LIVE_OWNER=BOT_OWNER [%CURRENT%]: "
if not defined LIVE_OWNER if defined CFG_OWNER goto :ask_proxy
if not defined LIVE_OWNER goto :owner_missing
set "CHECK_VAL=%LIVE_OWNER%"
"%PHP_BIN%" -r "exit(preg_match('/^[1-9][0-9]*$/', trim((string)getenv('CHECK_VAL'))) === 1 ? 0 : 1);"
set "CHECK_VAL="
if not errorlevel 1 goto :ask_proxy
set "LIVE_OWNER="
echo [WARN] BOT_OWNER must be a numeric Telegram user id (digits only).
goto :ask_owner

:owner_missing
echo [WARN] BOT_OWNER cannot be empty.
goto :ask_owner

:ask_proxy
set "CURRENT=none, direct connection"
if defined CFG_PROXY set "CURRENT=%CFG_PROXY%"
set /p "LIVE_PROXY=BOT_PROXY [%CURRENT%]: "
if not defined LIVE_PROXY goto :save_config
if /i "%LIVE_PROXY%"=="none" goto :save_config
set "CHECK_VAL=%LIVE_PROXY%"
"%PHP_BIN%" -r "exit(preg_match('#^[a-z][a-z0-9+.-]*://[^[:space:]]+$#i', trim((string)getenv('CHECK_VAL'))) === 1 ? 0 : 1);"
set "CHECK_VAL="
if not errorlevel 1 goto :save_config
set "LIVE_PROXY="
echo [WARN] BOT_PROXY must look like scheme://host:port, for example socks5h://127.0.0.1:2080
goto :ask_proxy

:save_config
rem The token travels to PHP through the environment; it is never printed and
rem never placed on a command line.
"%PHP_BIN%" -r "$f = (string)getenv('ENV_FILE'); $v = []; $L = @file($f); if (is_array($L)) { foreach ($L as $l) { $l = trim($l); if ($l === '') { continue; } if ($l[0] === '#') { continue; } $p = explode('=', $l, 2); if (count($p) === 2) { $val = trim($p[1]); $q = substr($val, 0, 1); if (in_array($q, [chr(39), chr(34)], true)) { $val = trim($val, $q); } $v[trim($p[0])] = $val; } } } $g = static function (string $k): string { return trim((string)getenv($k)); }; $v['BOT_TOKEN'] = $g('LIVE_TOKEN') !== '' ? $g('LIVE_TOKEN') : (string)($v['BOT_TOKEN'] ?? ''); $v['BOT_OWNER'] = $g('LIVE_OWNER') !== '' ? $g('LIVE_OWNER') : (string)($v['BOT_OWNER'] ?? ''); $p = $g('LIVE_PROXY'); if ($p !== '') { $v['BOT_PROXY'] = (strcasecmp($p, 'none') === 0) ? '' : $p; } else { $v['BOT_PROXY'] = (string)($v['BOT_PROXY'] ?? ''); } $d = ['INSTALL_KEY' => 'live-local-key', 'DB_TYPE' => 'sqlite', 'DB_FILE' => 'storage/db/live.sqlite', 'LOG_LEVEL' => 'debug', 'TIMEZONE' => 'Asia/Tehran', 'VPS_WEBHOOK_QUEUE' => 'false', 'VPS_AUTO_BACKUP' => 'false', 'REDIS_ENABLED' => 'false']; $o = []; foreach (array_merge(['BOT_TOKEN', 'BOT_OWNER', 'BOT_PROXY'], array_keys($d)) as $k) { $o[$k] = (string)($v[$k] ?? ''); if ($o[$k] === '') { $o[$k] = (string)($d[$k] ?? ''); } } foreach ($v as $k => $val) { if (!isset($o[$k])) { $o[$k] = $val; } } $s = '# uploderbot - local live-test configuration (generated by live-test.bat)' . PHP_EOL; foreach ($o as $k => $val) { $s .= $k . '=' . $val . PHP_EOL; } exit(file_put_contents($f, $s) === false ? 1 : 0);"
set "RC=%ERRORLEVEL%"
set "LIVE_TOKEN="
set "LIVE_OWNER="
set "LIVE_PROXY="
if not "%RC%"=="0" goto :config_write_failed
echo [ OK ] Saved %ENV_FILE%
if /i "%CONFIG_RETURN%"=="preflight" (
    set "CONFIG_RETURN="
    goto :preflight_have_config
)
if defined CMD exit /b 0
pause
goto :menu

:config_write_failed
echo [FAIL] Could not write %ENV_FILE% (see the message above).
goto :fail_exit


rem =============================== pre-flight ===============================

:preflight
rem Runs every check that must pass before the launcher talks to Telegram or
rem touches the live database. Any failure jumps to :fail_exit. PHP_FLAGS is
rem rebuilt from scratch here, so repeated menu cycles stay idempotent.
set "PHP_FLAGS="
"%PHP_BIN%" -r "exit(version_compare(PHP_VERSION, '%MIN_PHP%', '>=') ? 0 : 1);"
if errorlevel 1 goto :php_too_old
"%PHP_BIN%" -r "echo '[INFO] PHP ', PHP_VERSION, ' at ', PHP_BINARY, PHP_EOL;"
"%PHP_BIN%" -r "exit(extension_loaded('pdo_sqlite') ? 0 : 1);"
if not errorlevel 1 goto :sqlite_ready
set "PHP_FLAGS=-d extension=pdo_sqlite"
"%PHP_BIN%" %PHP_FLAGS% -r "exit(extension_loaded('pdo_sqlite') ? 0 : 1);"
if errorlevel 1 goto :no_sqlite

:sqlite_ready
echo [INFO] SQLite driver ready

rem Without a trust store cURL reports every HTTPS site as untrusted.
rem Verification is never disabled; a bundle is located instead.
"%PHP_BIN%" %PHP_FLAGS% -r "exit(((string)ini_get('curl.cainfo') !== '' && is_file((string)ini_get('curl.cainfo'))) ? 0 : 1);"
if not errorlevel 1 (
    echo [INFO] HTTPS trust store: configured in php.ini
    goto :preflight_config
)
if not exist "%CA_FILE%" goto :no_ca_bundle
set "PHP_FLAGS=%PHP_FLAGS% -d "curl.cainfo=%CA_FILE%" -d "openssl.cafile=%CA_FILE%""
echo [INFO] HTTPS trust store: %CA_FILE%

:preflight_config
if exist "%ENV_FILE%" goto :preflight_have_config
if defined CMD goto :config_missing
echo [INFO] %ENV_FILE% not found - let's create it.
set "CONFIG_RETURN=preflight"
goto :configure

:preflight_have_config
call :read_env_file
if errorlevel 1 goto :config_invalid
set "CHECK_VAL=%CFG_OWNER%"
"%PHP_BIN%" -r "exit(preg_match('/^[1-9][0-9]*$/', trim((string)getenv('CHECK_VAL'))) === 1 ? 0 : 1);"
set "CHECK_VAL="
if errorlevel 1 goto :config_invalid_owner
set "LIVE_KEY=%DEFAULT_KEY%"
if defined CFG_KEY set "LIVE_KEY=%CFG_KEY%"
echo [INFO] Config %ENV_FILE%: owner id %CFG_OWNER%
if defined CFG_PROXY goto :preflight_proxy
echo [INFO] Proxy: none, direct connection
goto :preflight_ok

:preflight_proxy
rem A quick TCP probe, so a stopped proxy client is reported in plain words.
set "CHECK_PROXY=%CFG_PROXY%"
"%PHP_BIN%" -r "$u = parse_url((string)getenv('CHECK_PROXY')); if (!is_array($u) || empty($u['host']) || empty($u['port'])) { echo '[WARN] Could not parse BOT_PROXY - expected scheme://host:port', PHP_EOL; exit(0); } $f = @fsockopen($u['host'], (int)$u['port'], $en, $es, 2); if ($f) { fclose($f); echo '[INFO] Proxy ', $u['host'], ':', $u['port'], ' is accepting connections', PHP_EOL; exit(0); } echo '[WARN] Proxy ', $u['host'], ':', $u['port'], ' is not accepting connections', PHP_EOL, '       Start your proxy or VPN client, or choose a direct connection in: live-test.bat config', PHP_EOL;"
set "CHECK_PROXY="

:preflight_ok
echo [ OK ] Pre-flight checks passed
exit /b 0

:php_too_old
"%PHP_BIN%" -r "echo '[FAIL] PHP ', PHP_VERSION, ' was found.', PHP_EOL;"
echo        PHP %MIN_PHP% or newer is required.
echo        Make sure PHP_BIN points to a working php.exe.
goto :fail_exit

:no_sqlite
echo [FAIL] The pdo_sqlite extension could not be loaded.
echo        Enable "extension=pdo_sqlite" in php.ini and run the launcher again.
goto :fail_exit

:no_ca_bundle
echo [FAIL] No CA certificate bundle is available, so HTTPS calls cannot be verified.
echo        Download https://curl.se/ca/cacert.pem to:
echo            %CA_FILE%
echo        or point the UPLODERBOT_CAINFO variable to a PEM file,
echo        or set curl.cainfo in php.ini.
goto :fail_exit

:config_missing
echo [FAIL] %ENV_FILE% does not exist. Create it with:  live-test.bat config
goto :fail_exit

:config_invalid
echo [FAIL] %ENV_FILE% is not usable: %CFG_ERROR%
echo        Fix it with:  live-test.bat config
goto :fail_exit

:config_invalid_owner
echo [FAIL] BOT_OWNER in %ENV_FILE% must be a numeric Telegram user id.
echo        Fix it with:  live-test.bat config
goto :fail_exit


rem ================================ helpers =================================

:find_php
rem Prefers PHP_BIN from the environment, then PATH, then common local install.
if defined PHP_BIN if exist "%PHP_BIN%" exit /b 0
set "PHP_BIN="
for /f "delims=" %%P in ('where php 2^>nul') do if not defined PHP_BIN set "PHP_BIN=%%P"
if not defined PHP_BIN if exist "C:\ProgramLang\php\php.exe" set "PHP_BIN=C:\ProgramLang\php\php.exe"
if not defined PHP_BIN goto :no_php
exit /b 0

:read_env_file
rem Loads the non-secret values of %ENV_FILE% into CFG_* variables with pure
rem batch parsing and returns exit code 1 when the file is missing or has no
rem usable token.
set "CFG_HASTOKEN=0"
set "CFG_OWNER="
set "CFG_PROXY="
set "CFG_KEY="
set "CFG_ERROR=unknown error"
if not exist "%ENV_FILE%" (
    set "CFG_ERROR=%ENV_FILE% not found"
    exit /b 1
)
for /f "usebackq eol=# tokens=1,* delims==" %%A in ("%ENV_FILE%") do (
    if /i "%%A"=="BOT_TOKEN" if not "%%~B"=="" set "CFG_HASTOKEN=1"
    if /i "%%A"=="BOT_OWNER" set "CFG_OWNER=%%~B"
    if /i "%%A"=="BOT_PROXY" set "CFG_PROXY=%%~B"
    if /i "%%A"=="INSTALL_KEY" set "CFG_KEY=%%~B"
)
if "%CFG_HASTOKEN%"=="0" (
    set "CFG_ERROR=BOT_TOKEN is empty"
    exit /b 1
)
exit /b 0

:ensure_db
rem setup.php is idempotent (CREATE TABLE IF NOT EXISTS plus migrations), so it
rem is run quietly on every start and shown in full only when it fails.
if not defined LIVE_KEY set "LIVE_KEY=%DEFAULT_KEY%"
if not exist "storage\db" mkdir "storage\db"
if exist "%LIVE_DB%" goto :ensure_db_run
echo [INFO] Creating live database %LIVE_DB%
:ensure_db_run
"%PHP_BIN%" %PHP_FLAGS% bin\setup.php "%LIVE_KEY%" >nul
if not errorlevel 1 exit /b 0
echo [FAIL] Database setup failed. Details:
"%PHP_BIN%" %PHP_FLAGS% bin\setup.php "%LIVE_KEY%"
goto :fail_exit

:no_php
echo [FAIL] php.exe was not found.
echo        Install PHP %MIN_PHP% or newer and add it to PATH, or set the PHP_BIN variable.
if not defined CMD pause
exit /b 1

:fail_exit
if defined CMD exit /b 1
pause
goto :menu

:usage
call :print_usage
exit /b 0

:print_usage
echo Usage: live-test.bat [command]
echo(
echo   Commands:
echo     (no command)     open the interactive menu
echo     start            start the bot (long-polling + job queue)
echo     reset            delete the live database, recreate it and start
echo     clear-webhook    delete the webhook on Telegram and start
echo     diag             check Telegram API, proxy and webhook status
echo     logs             show the last 40 lines of the newest error log
echo     config           create or update .env.live (token, owner id, proxy)
echo     test             run the offline regression tests
echo     help             show this help
echo(
echo   Environment:
echo     PHP_BIN             path to php.exe (default: PATH, then C:\ProgramLang\php\php.exe)
echo     UPLODERBOT_CAINFO   PEM bundle for HTTPS (default: deploy\cacert.pem)
exit /b 0
