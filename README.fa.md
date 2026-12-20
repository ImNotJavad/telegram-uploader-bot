# ربات آپلودر تلگرام (`uploderbot`)

[![CI](https://github.com/ImNotJavad/telegram-uploader-bot/actions/workflows/ci.yml/badge.svg)](https://github.com/ImNotJavad/telegram-uploader-bot/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-8.4%20%7C%208.5-777BB4?logo=php&logoColor=white)](composer.json)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![Zero Dependencies](https://img.shields.io/badge/PHP%20Dependencies-Zero-brightgreen.svg)](composer.json)
[![Automated Tests](https://img.shields.io/badge/Offline%20Tests-245%20Passing-blue.svg)](tests/suite.php)

**[English](README.md)** | **فارسی (Persian)**

یک **ربات آپلودر و اشتراک‌گذاری فایل تلگرام با PHP 8.4/8.5 و بدون هیچ وابستگی خارجی**، ساخته‌شده بر پایه معماری **Clean Web-Root (`public/`)**، **ماژولار (Feature-Modular)**، **Pure PDO** (پشتیبانی هم‌زمان از MySQL 8 و SQLite)، **کش لایه‌ای Redis/APCu/DB** و **دیمون صف کارها (Worker Daemon)**.

---

## ویژگی‌های کلیدی

- **آپلود تکی، گروهی و دسته‌جمعی (Bundle):** پشتیبانی از عکس، ویدیو، فایل، موزیک، ویس، گیف و استیکر با کد اشتراک اختصاصی، اسلاگ سفارشی، قالب کپشن پویا (`{TYPE}`, `{SIZE}`, `{DATE}`, `{TIME}`, `{NAME}`)، ویرایشگر بسته، تگ‌گذاری، جستجوی اینلاین، علاقه‌مندی، لایک و فهرست پرطرفدارها.
- **کنترل دسترسی و تحویل رسانه:** رمزگذاری روی فایل‌ها (هش bcrypt)، محدودیت تعداد دانلود، انقضای لینک، تایمر حذف خودکار (حالت حذف کامل و حالت ویرایش اطلاعیه)، قفل فوروارد (Protect Content) و کوتاه‌کننده لینک مجهز به **Circuit Breaker** و آدرس پشتیبان.
- **قفل‌های عضویت، زیرمجموعه‌گیری و سین:** قفل جوین چندکاناله (شامل قفل زمان‌دار و هدف عضو)، قفل دعوت کاربر (Referral Lock)، قفل بازدید (Seen) و گزارش خودکار خروج اعضا.
- **مدیریت دسترسی سطح‌بندی‌شده (RBAC):** تفکیک کامل مالک (Owner) و ساب‌ادمین‌ها با مجوزهای دقیق (`upload`, `media`, `locks`, `broadcast`, `stats`, `tickets`, `settings`, `users`, `resellers`)، آنتی‌اسپم پلکانی و لاگ ممیزی.
- **آپلود عمومی، VIP و سیستم تیکت:** ارسال رسانه توسط کاربران با سهمیه روزانه، صف تأیید ادمین و عضویت VIP، سیستم تیکت پشتیبانی، فرم ارتباط با ما، لینک‌های کمپین UTM، ارسال زمان‌بندی‌شده به کانال و همگانی‌سازی هوشمند با مدیریت محدودیت `429`.
- **دوزبانه کامل ۰ تا ۱۰۰ (فارسی و انگلیسی) + جهت‌دهی خودکار RTL/LTR:** ترجمه ۱۰۰٪ تمام ۹ ماژول، پیام‌ها، دکمه‌های کیبورد، دکمه‌های شیشه‌ای، پنل مدیریت، تنظیمات، میدل‌ورها، جاب‌ها و اعلان‌های بین‌کاربری (`config/lang/{fa,en}.php` — ۶۶۳ کلید با تطابق ۱:۱) همراه با موتور خودکار Unicode Bidi (`RLM`/`LRM` و ایزوله‌سازی `LRI`/`RLI`..`PDI` در `Shared\Bidi`) برای رندر دقیق راست‌چین فارسی و چپ‌چین انگلیسی در تمامی کلاینت‌های تلگرام، تغییر تقویم شمسی/میلادی و رفرش لحظه‌ای کیبورد با `/lang`.
- **امنیت پیش‌فرض:** وب‌روت ایزوله روی `public/webhook.php`، بررسی Fail-Closed برای `X-Telegram-Bot-Api-Secret-Token` و `CRON_KEY`، اعتبارسنجی کامل گواهی TLS، سانسور خودکار اطلاعات حساس/پراکسی در لاگ‌ها و ۱۴ مایگریشن idempotent.
- **سیستم پلاگین توسعه‌پذیر:** پشتیبانی از پلاگین‌های مبتنی بر هوک (`plugins/Sample/Plugin.php`) بدون دستکاری هسته.

> برای فهرست کامل قابلیت‌ها فایل **[FEATURES.md](FEATURES.md)** و برای جزئیات معماری فایل **[ARCHITECTURE.md](ARCHITECTURE.md)** را ببینید.

---

## نمودار معماری

```mermaid
flowchart LR
    TG["Telegram Bot API"] -->|Webhook HTTPS| NGINX["Nginx (فقط پوشه public/)"]
    NGINX -->|FastCGI| PHP["PHP-FPM 8.4/8.5\npublic/webhook.php"]
    TG -.->|Long Polling محلی| POLL["bin/poll.php"]
    PHP --> PIPE["پایپ‌لاین ۸ مرحله‌ای میدل‌ور\n+ روتر Lazy DI (۹ ماژول)"]
    POLL --> PIPE
    PIPE --> DB[("MySQL 8 / SQLite\nPure PDO + ۱۴ مایگریشن")]
    PIPE --> CACHE[("کش Redis / APCu / DB")]
    PIPE -->|ارسال به صف| WORKER["دیمون bin/worker.php\n(blPop + همگانی 429 + حذف خودکار)"]
    WORKER --> DB
    WORKER --> TG
```

### ساختار پروژه

```text
.
├── public/webhook.php        ← تنها نقطه ورود HTTP (وب‌روت امن Nginx/Apache)
├── bin/                      ← اسکریپت‌های CLI: poll.php, worker.php, cron.php, setup.php, setwebhook.php
├── config/                   ← app.php, settings-schema.php, lang/{fa,en}.php
├── database/migrations/      ← ۱۴ مایگریشن شماره‌دار و idempotent (001..014)
├── deploy/                   ← کانفیگ Nginx، Supervisor، systemd، نصب‌کننده Ubuntu و CA Bundle
├── plugins/Sample/           ← افزونه نمونه (هوک تحویل + فرمان /ping)
├── src/
│   ├── Core/                 ← App, Container, Router, Middleware/, Jobs/, Database, Cache, TelegramAPI, Logger
│   ├── Shared/               ← Bidi (RTL/LTR), Lang, Keyboard, Channel, Link, Validator, Enums/, Jalali
│   └── Modules/              ← User, Upload, Media, Locks, Analytics, Broadcast, Tickets, PublicUpload, Admin
├── storage/                  ← لاگ‌ها، قفل‌ها و دیتابیس زمان اجرا (خارج از Git)
├── tests/                    ← Bootstrap/, Unit/, Feature/ (01..09), lint.php, check.php, suite.php
├── Dockerfile                ← ایمیج تولیدی PHP 8.4 FPM
└── docker-compose.yml        ← Nginx + PHP-FPM + Worker + MySQL 8.4 + Redis 7
```

---

## راه‌اندازی سریع

### ۱. اجرا با Docker Compose (پیشنهادی برای سرور)

```bash
cp .env.example .env
# تنظیم BOT_TOKEN، BOT_OWNER، INSTALL_KEY، DB_PASS و MYSQL_ROOT_PASSWORD در .env

docker compose up -d --build
docker compose exec php php bin/setup.php YOUR_INSTALL_KEY
docker compose exec php php bin/setwebhook.php YOUR_INSTALL_KEY set https://bot.example.com/webhook.php
```

برای اطمینان از سلامت سیستم، به‌عنوان مالک دستور `/start` و `/health` را به ربات بفرستید.

### ۲. نصب مستقیم روی VPS (Ubuntu / Debian)

```bash
bash deploy/install-vps.sh
cp .env.example .env && chmod 600 .env
# تکمیل متغیرهای .env

composer dump-autoload --optimize --no-dev
php bin/setup.php YOUR_INSTALL_KEY
php bin/setwebhook.php YOUR_INSTALL_KEY set https://bot.example.com/webhook.php
```

تنظیم `root` وب‌سرور Nginx را دقیقاً روی پوشه `public/` قرار دهید ([`deploy/nginx.conf`](deploy/nginx.conf)) و دیمون صف کارها را با [`deploy/supervisor-worker.conf`](deploy/supervisor-worker.conf) یا [`deploy/uploderbot-worker.service`](deploy/uploderbot-worker.service) اجرا کنید.

### ۳. توسعه و تست محلی (SQLite + Long Polling، بدون نیاز به HTTPS)

```bash
cp .env.live.example .env.live
# تنظیم BOT_TOKEN، BOT_OWNER و در صورت نیاز BOT_PROXY

php -d extension=pdo_sqlite bin/poll.php --with-jobs --verbose
```

در ویندوز می‌توانید از دستور `live-test.bat start` هم استفاده کنید.

---

## تست و تضمین کیفیت (QA)

اجرای کامل مجموعه تست‌های آفلاین (حتی بدون `vendor/`):

```bash
composer validate --strict
php tests/lint.php                                  # بررسی نحوی ۱۵۰ فایل PHP
php -d extension=pdo_sqlite tests/check.php         # ممیزی ۱۰۰٪ مسیرها، کال‌بک‌ها، استپ‌ها و تطابق کلیدهای زبان
php -d extension=pdo_sqlite tests/suite.php --reset # اجرای ۲۴۵ تست Unit و Feature روی SQLite
```

تست آفلاین ورکر و کرون:

```bash
UPLODERBOT_CONFIG=tests/config.test.php php -d extension=pdo_sqlite bin/worker.php --once --stop-when-empty
UPLODERBOT_CONFIG=tests/config.test.php php -d extension=pdo_sqlite bin/cron.php
```

---

## توسعه با هوش مصنوعی (AI Development)

این پروژه با **هوش مصنوعی Antigravity (Google Gemini)** توسعه، بازآرایی، ممیزی امنیتی، بهینه‌سازی کارایی و به‌طور کامل دوزبانه (فارسی راست‌چین + انگلیسی چپ‌چین) شده است.

## مشارکت و امنیت

- پیش از ارسال Pull Request، راهنمای **[CONTRIBUTING.md](CONTRIBUTING.md)** را مطالعه کنید.
- برای گزارش مشکلات امنیتی طبق **[SECURITY.md](SECURITY.md)** اقدام کنید.
- هرگز فایل‌های `.env`، `.env.live`، `*.sqlite` یا لاگ‌ها را در مخزن کامیت نکنید.

## مجوز (License)

منتشرشده تحت مجوز **[MIT](LICENSE)** © 2026 ImNotJavad.
