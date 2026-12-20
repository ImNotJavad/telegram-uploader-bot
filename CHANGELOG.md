# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-20

### Added
- **Core Bot Platform:** Modular, zero-dependency PHP 8.4/8.5 Telegram Media Uploader & File-Sharing Bot with Clean Web-Root (`public/webhook.php`), Reflection-based DI Container, 8-stage Middleware Pipeline, Lazy DI Router, Pure PDO (MySQL 8 & SQLite), Redis/APCu/DB cache, JobQueue Worker Daemon, and 14 idempotent migrations.
- **9 Feature Modules:** User/Download/Discovery, Single & Batch Upload, Media CRUD & Bundle Editor, Force-Join/Referral/Seen Locks, Analytics & Health, 429-aware Broadcast, Support Tickets & Contact, Public Upload & VIP Quotas, and Admin/RBAC/UTM/Backup.
- **100% Bilingual UI (`fa` / `en`) & Unicode Bidi RTL/LTR Engine:** Complete 0-to-100 localization across all 9 modules, user & admin keyboards, inline menus, callback alerts, settings schema, middleware, background jobs, and cross-user notifications (`config/lang/fa.php` & `en.php` — 663 keys with 1:1 parity), with automatic Unicode Bidi paragraph anchoring (`RLM`/`LRM`) and directional isolates (`LRI`/`RLI`..`PDI`) in `Shared\Bidi`, Gregorian/Jalali date adaptation, and instant `/lang` keyboard refresh.
- **Production Deployment Stack:** Hardened `Dockerfile`, `docker-compose.yml` (Nginx, PHP-FPM, Worker, MySQL 8.4, Redis 7 with healthchecks), Ubuntu VPS setup script (`deploy/install-vps.sh`), Supervisor/systemd worker configs, and `.dockerignore`.
- **Open-Source Community & CI Infrastructure:** MIT License, bilingual `README.md` & `README.fa.md`, `FEATURES.md`, `ARCHITECTURE.md`, `SECURITY.md`, `CONTRIBUTING.md`, unified single-job GitHub Actions CI (`ci.yml`), and Issue/PR templates.
- **AI Development:** Developed, audited, performance-tuned, localized, and prepared for open-source release with **AI — Antigravity (Google Gemini)**.

### Security & Hardening
- Made webhook `X-Telegram-Bot-Api-Secret-Token` and HTTP `bin/cron.php` (`CRON_KEY`) authentication fail-closed.
- Enforced strict TLS verification with automatic CA bundle fallback (`deploy/cacert.pem`) and proxy credential redaction in logs and CLI banners.
- Enforced full RBAC permission checks across all admin sub-routes, callbacks, interactive steps, and instant-upload handlers.
- Added guards against owner self-ban, duplicate UTM links, duplicate bundle files, 1024-char Telegram caption overflow (accounting for Bidi markers), 64-byte callback data overflow, 50 MB Bot API backup limit, and closed-ticket replies.
- Added `.dockerignore` and isolated Nginx volume mount to `./public:ro` in Docker Compose.

### Performance
- Reused persistent HTTP/TLS cURL handles (`CURLOPT_TCP_NODELAY`, disabled `Expect: 100-continue`), isolated multipart uploads, added separate polling handle, single-item `callBatch()` fast path, and 3-attempt transient network retry.
- Added Circuit Breaker (`300s` cooldown + tight timeouts + optional fallback endpoint) to `Shared\Link` URL shortener.
- Eliminated redundant per-request DB queries via `Context::lang()` / `Context::isVip()`, in-memory `Settings::set()` merge, no-op `clearStep()` skip, SQLite memory PRAGMAs, and migration `014_performance_indexes.php`.
- Resolved all missing `answerCallback()` acknowledgements across inline UI controllers.
