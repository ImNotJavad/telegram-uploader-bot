# Telegram Uploader Bot (`uploderbot`)

[![CI](https://github.com/ImNotJavad/telegram-uploader-bot/actions/workflows/ci.yml/badge.svg)](https://github.com/ImNotJavad/telegram-uploader-bot/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-8.4%20%7C%208.5-777BB4?logo=php&logoColor=white)](composer.json)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![Zero Dependencies](https://img.shields.io/badge/PHP%20Dependencies-Zero-brightgreen.svg)](composer.json)
[![Automated Tests](https://img.shields.io/badge/Offline%20Tests-245%20Passing-blue.svg)](tests/suite.php)

**English** | **[فارسی (Persian)](README.fa.md)**

A production-ready, **zero-dependency PHP 8.4/8.5 Telegram Media Uploader & File-Sharing Bot** designed with a **Clean Web-Root** (`public/`), **Feature-Modular Architecture**, **Pure PDO** (MySQL 8 & SQLite), **Redis/APCu/DB caching**, and an asynchronous **Worker Daemon**.

---

## Highlights

- **Single, Group & Bulk Media Bundles:** Upload photos, videos, documents, audio, voice, animations, or stickers with unique share codes, custom slugs, dynamic caption templates (`{TYPE}`, `{SIZE}`, `{DATE}`, `{TIME}`, `{NAME}`), bundle editor, tags, inline search, favorites, likes, and trending rankings.
- **Access & Delivery Controls:** Password-protected bundles (bcrypt-hashed), download limits, link expiry, auto-delete timers (`delete` & `edit-notice` modes), protect-content toggle, and optional link shortener with a built-in **Circuit Breaker** + fallback endpoint.
- **Force-Join, Referral & Seen Locks:** Multi-channel force-join locks (including timed & target-member rules), referral locks, view-based ("seen") locks, and automatic left-member notifications.
- **Role-Based Access Control (RBAC):** Owner and granular sub-admin permissions (`upload`, `media`, `locks`, `broadcast`, `stats`, `tickets`, `settings`, `users`, `resellers`), anti-spam rate limiting, and audit logs.
- **Public Upload, VIP & Support Tickets:** User-submitted media with daily quotas, moderator approval queue and VIP tiers, built-in support ticket system, direct contact form, UTM campaign tracking, scheduled channel posts, and chunked 429-aware broadcasts.
- **100% Bilingual UI (Persian & English) + Automatic RTL/LTR Bidi Formatting:** Complete 0-to-100 localization across all 9 modules, user & admin keyboards, inline menus, callback toasts, settings schema, middleware, background jobs, and cross-user notifications (`config/lang/{fa,en}.php` — 663 keys with 1:1 parity), with automatic Unicode Bidirectional anchoring (`RLM`/`LRM` + `LRI`/`RLI`..`PDI` via `Shared\Bidi`), Gregorian/Jalali date adaptation, and instant `/lang` keyboard refresh.
- **Security Hardened by Default:** Isolated `public/webhook.php` web-root, fail-closed `X-Telegram-Bot-Api-Secret-Token` and HTTP `CRON_KEY` validation, strict TLS CA verification, proxy credential redaction in logs, and 14 idempotent database migrations.
- **Extensible Plugin System:** Hook-based plugins (`plugins/Sample/Plugin.php`) without touching core files.

> See **[FEATURES.md](FEATURES.md)** for the complete feature catalog and **[ARCHITECTURE.md](ARCHITECTURE.md)** for deep architectural notes.

---

## Architecture

```mermaid
flowchart LR
    TG["Telegram Bot API"] -->|Webhook HTTPS| NGINX["Nginx (public/ only)"]
    NGINX -->|FastCGI| PHP["PHP-FPM 8.4/8.5\npublic/webhook.php"]
    TG -.->|Long Polling Dev| POLL["bin/poll.php"]
    PHP --> PIPE["8-Stage Middleware Pipeline\n+ Lazy DI Router (9 Modules)"]
    POLL --> PIPE
    PIPE --> DB[("MySQL 8 / SQLite\nPure PDO + 14 Migrations")]
    PIPE --> CACHE[("Redis / APCu / DB Cache")]
    PIPE -->|Enqueue Jobs| WORKER["bin/worker.php Daemon\n(blPop + 429 Broadcast + Auto-Delete)"]
    WORKER --> DB
    WORKER --> TG
```

### Repository Structure

```text
.
├── public/webhook.php        # Only HTTP entry point (isolated web-root)
├── bin/                      # CLI entrypoints: poll.php, worker.php, cron.php, setup.php, setwebhook.php
├── config/                   # app.php, settings-schema.php, lang/{fa,en}.php
├── database/migrations/      # 14 numbered idempotent migrations (001..014)
├── deploy/                   # Nginx, Supervisor, systemd, Ubuntu installer, CA bundle
├── plugins/Sample/           # Hook-based sample plugin (/ping + delivery hook)
├── src/
│   ├── Core/                 # App, Container, Router, Middleware/, Jobs/, Database, Cache, TelegramAPI, Logger
│   ├── Shared/               # Bidi (RTL/LTR), Lang, Keyboard, Channel, Link, Validator, Enums/, Jalali
│   └── Modules/              # User, Upload, Media, Locks, Analytics, Broadcast, Tickets, PublicUpload, Admin
├── storage/                  # Runtime logs/, locks/, db/, tmp/ (gitignored)
├── tests/                    # Bootstrap/, Unit/, Feature/ (01..09), lint.php, check.php, suite.php
├── Dockerfile                # Production PHP 8.4 FPM image
└── docker-compose.yml        # Nginx + PHP-FPM + Worker + MySQL 8.4 + Redis 7
```

---

## Quick Start

### 1. Docker Compose (Recommended for Production)

```bash
cp .env.example .env
# Edit .env: set BOT_TOKEN, BOT_OWNER, INSTALL_KEY, DB_PASS, MYSQL_ROOT_PASSWORD

docker compose up -d --build
docker compose exec php php bin/setup.php YOUR_INSTALL_KEY
docker compose exec php php bin/setwebhook.php YOUR_INSTALL_KEY set https://bot.example.com/webhook.php
```

Verify everything is healthy by sending `/start` and `/health` to your bot as the owner.

### 2. Direct Ubuntu / Debian VPS Deployment

```bash
bash deploy/install-vps.sh
cp .env.example .env && chmod 600 .env
# Edit .env with your credentials

composer dump-autoload --optimize --no-dev
php bin/setup.php YOUR_INSTALL_KEY
php bin/setwebhook.php YOUR_INSTALL_KEY set https://bot.example.com/webhook.php
```

Point Nginx `root` strictly to `public/` using [`deploy/nginx.conf`](deploy/nginx.conf), and run the queue daemon via [`deploy/supervisor-worker.conf`](deploy/supervisor-worker.conf) or [`deploy/uploderbot-worker.service`](deploy/uploderbot-worker.service).

### 3. Local Development (SQLite + Long Polling, No HTTPS Required)

```bash
cp .env.live.example .env.live
# Edit .env.live: set BOT_TOKEN, BOT_OWNER, optional BOT_PROXY

php -d extension=pdo_sqlite bin/poll.php --with-jobs --verbose
```

On Windows you can also use `live-test.bat start`.

---

## Testing & Quality Assurance

Run the complete zero-dependency offline QA suite:

```bash
composer validate --strict
php tests/lint.php                                  # PHP syntax lint (150 files)
php -d extension=pdo_sqlite tests/check.php         # 100% DI route, callback, step & i18n parity audit
php -d extension=pdo_sqlite tests/suite.php --reset # 245 Unit & Feature tests on SQLite
```

Verify background worker and cron entrypoints offline:

```bash
UPLODERBOT_CONFIG=tests/config.test.php php -d extension=pdo_sqlite bin/worker.php --once --stop-when-empty
UPLODERBOT_CONFIG=tests/config.test.php php -d extension=pdo_sqlite bin/cron.php
```

---

## AI Development

This project was developed, refactored, security-audited, performance-optimized, and fully localized (100% Persian RTL & English LTR with Unicode Bidi) with **AI — Antigravity (Google Gemini)**.

## Contributing & Security

- Read **[CONTRIBUTING.md](CONTRIBUTING.md)** before opening a pull request.
- Report security issues privately following **[SECURITY.md](SECURITY.md)**.
- Never commit `.env`, `.env.live`, `*.sqlite`, or log files.

## License

Released under the **[MIT License](LICENSE)** © 2026 ImNotJavad.
