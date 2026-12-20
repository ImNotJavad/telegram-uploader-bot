# 🏗️ معماری uploderbot (Clean Web-Root + Feature-Modular)

معماری لایه‌ای و ماژولار بر پایه **Clean Web-Root (`public/` ایزوله) + Feature Modules (`src/Modules/*`) + DI Container + Middleware Pipeline + Pure PDO + Worker Daemon**، بهینه‌شده برای **PHP 8.4/8.5 + Nginx + MySQL 8 + Redis 7**.

---

## ۱. نقشه لایه‌ها

```
ورودی‌ها (public/ & bin/)     هسته (src/Core/)               ماژول‌ها (src/Modules/*)          ابزارهای مشترک (src/Shared/)
─────────────────────────     ──────────────────────────     ──────────────────────────────     ─────────────────────────────
public/webhook.php        ──▶ App + Container (Autowire) ──▶ ModuleLoader (Auto-Discovery) ──▶ Keyboard, Channel, Link
bin/worker.php (blPop)        ├── Env & Config               ├── User/         (Start, DL)       MediaDetect, TextHelper
bin/poll.php (Local Dev)      ├── MiddlewarePipeline (8)     ├── Upload/       (Single/Batch)    Validator, CodeGen, Lang
bin/cron.php (Fallback)       ├── Router (Lazy DI + RBAC)    ├── Media/        (CRUD, Editor)    Bidi (RTL/LTR), jdf.php
bin/setup.php (Install)       ├── JobQueue / Redis           ├── Locks/        (Join, Seen)      Enums/*
bin/setwebhook.php            ├── PluginManager              ├── Analytics/    (Stats, Health)
                              └── Logger & Migrator          ├── Broadcast/    (Batch + 429)
                                                             ├── Tickets/      (Support, Bugs)
                                                             ├── PublicUpload/ (Quota, VIP)
                                                             └── Admin/        (Panel, RBAC, UTM, Backup)
```

---

## ۲. مرزبندی امنیتی وب‌روت

- تنها پوشه `public/` (`public/webhook.php`) به‌عنوان `root` در `deploy/nginx.conf` و `deploy/nginx-docker.conf` سرو می‌شود.
- تمام فایل‌های پیکربندی (`config/`, `.env*`)، کد منبع (`src/`)، اسکریپت‌های اجرا (`bin/`)، مایگریشن‌ها (`database/`)، لاگ‌ها/دیتابیس‌های محلی (`storage/`) و تست‌ها (`tests/`) بیرون از دسترس مستقیم HTTP قرار دارند.

---

## ۳. جریان یک آپدیت (`App::handleUpdate` → `MiddlewarePipeline`)

هر آپدیت در DTO تغییرناپذیر `Update` (`readonly`) قرار گرفته و از ۸ میان‌افزار در `src/Core/Middleware/` عبور می‌کند:

1. `FilterUnsupportedUpdateMiddleware`: ثبت و هشدار لفت (`chat_member=left`)، عبور `inline_query` و حذف پیام‌های گروه/خالی.
2. `NoopCallbackMiddleware`: پاسخ سریع به دکمه‌های `noop` پیش از کوئری دیتابیس.
3. `LoadUserContextMiddleware`: واکشی کاربر و وضعیت ساب‌ادمین در یک کوئری (`UserRepository::findWithAdmin`) و ساخت `Context`.
4. `BotStatusMiddleware`: محدودیت غیرادمین در زمان خاموشی با `offline_text`.
5. `BanGuardMiddleware`: مسدودسازی کاربران بن‌شده.
6. `AntiSpamMiddleware`: ردیابی نرخ پیام در Redis/DB همراه با جریمه پلکانی (میوت ۵ دقیقه و بن خودکار).
7. `AutoRegisterMiddleware`: ثبت خودکار کاربر جدید + رویداد `user.registered`.
8. `PluginReceivedMiddleware`: اجرای هوک قابل لغو `update.received`، سپس `Router::dispatch` روی مسیرهای ثبت‌شده توسط `ModuleLoader`.

---

## ۴. ماژولاریتی، تزریق وابستگی و روتر

- **`Container`** (`src/Core/Container.php`): Autowiring سازنده‌ها با `ReflectionClass`.
- **`ModuleLoader`** (`src/Core/ModuleLoader.php`): کشف خودکار `src/Modules/*/routes.php` و پاس دادن گاردهای مشترک (`adminOnly`, `ownerOnly`, `ownerGate`, `permRoute`)؛ بررسی دسترسی `perm` از طریق `Router::setPermissionResolver()` بدون وابستگی هسته به ماژول‌ها.
- **جداسازی کامل لایه داده و ویو**: هر ماژول کنترلرهای متمرکز، ریپازیتوری PDO خاص خود و قالب‌های UI مختص به همان دامنه را نگه می‌دارد.

---

## ۵. صف کارها، کش، مایگریشن و فضای ذخیره‌سازی

- **پشتیبانی صف:** `src/Core/Jobs/` شامل `DeleteMessageJob`, `EditNoticeJob`, `WebhookUpdateJob` و جاب‌های دامنه‌ای (`BroadcastJob`, `ScheduledChannelPostJob`, `BackupJob`) درون ماژول‌هایشان.
- **مایگریشن‌ها (`database/migrations/001_*.php .. 014_*.php`):** توسط `Migrator::loadDirectory()` به‌ترتیب نسخه بارگذاری و به‌صورت idempotent اجرا می‌شوند.
- **فایل‌های زمان اجرا (`storage/`):** لاگ‌های چرخشی ماهانه (`storage/logs/`), قفل کرون (`storage/locks/cron.lock`), دیتابیس محلی (`storage/db/`), فایل‌های موقت تست (`storage/tmp/`).

---

## ۶. تست‌ها (`tests/`)

```bash
php -d extension=pdo_sqlite tests/suite.php --reset
php -d extension=pdo_sqlite tests/suite.php --unit-only
php -d extension=pdo_sqlite tests/check.php
```
