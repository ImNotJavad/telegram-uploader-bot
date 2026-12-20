# Feature Catalog — Telegram Uploader Bot (`v1.0.0`)

A complete overview of every capability shipped in `uploderbot`.

---

## 1. Media Upload & Management (`Upload` & `Media`)
- **Single, Instant, Group & Bulk Uploads:** Supports photos, videos, documents, audio, voice notes, animations, and stickers with automatic deduplication (`file_unique_id`) and optional storage-channel backup.
- **Bundle Editor:** Add/remove/reorder files inside an existing bundle, edit captions, set custom thumbnails, toggle content protection, configure download limits (`max_dl`), set expiry timestamps, and attach searchable tags (with 64-byte callback safety).
- **Custom Slugs & Deep Links:** Clean `dl_<CODE>` (and legacy `get_<CODE>`) links plus custom vanity slugs (`dl_<slug>`).
- **Dynamic Caption Templates:** Supports `{TYPE}`, `{SIZE}`, `{DATE}`, `{TIME}`, `{NAME}`, `{DOWNLOADS}` placeholders and optional caption cleaner.
- **Media Channel Composer & Scheduling:** Publish single files or multi-part albums (`sendMediaGroup`) with inline download buttons, custom extra buttons, auto-delete timers, and scheduled future publishing (both Jalali and Gregorian date/time formats).
- **URL Shortener with Circuit Breaker:** Optional external link shortener with automatic failure cooldown, tight timeouts, and fallback API support.

## 2. User Experience & Discovery (`User`)
- **Favorites & Download History:** Personal saved items and recent download log per user.
- **Categories & Tags:** Browse bundles by tag/category.
- **Inline Search (`inline_query`):** Search bundles directly from any chat with media-type filters (`#photo`, `#video`, `#document`, etc.) and cursor pagination (`next_offset`).
- **Likes / Dislikes & Top Downloads:** Per-user deduplicated reactions and configurable trending list.
- **100% Bilingual UI (Persian & English) + Unicode Bidi Engine:** Instant language switching via `/lang` or keyboard button with immediate keyboard refresh, automatic Gregorian (`en`) / Jalali (`fa`) dates, and strict Unicode Bidi formatting (`RLM`/`LRM` + `LRI`/`RLI`..`PDI`) in `Shared\Bidi` so Persian renders strictly right-to-left and English strictly left-to-right across all Telegram clients.

## 3. Access Control & Locks (`Locks`)
- **Force-Join Locks:** Multi-channel membership checks with bot admin verification, plus temporary timed locks and target-member-count locks that auto-expire via `cron.php` / `worker.php`.
- **Seen Lock:** View-timer lock requiring users to browse channel posts before unlocking a file.
- **Referral Lock:** Require N successful referrals before unlocking downloads.
- **Password Protection:** Bcrypt-hashed per-bundle passwords.
- **Left-Channel Notices:** Automatic notification when a user leaves a monitored channel (`chat_member`).

## 4. Admin Panel, RBAC & Operations (`Admin`, `Analytics`, `Broadcast`)
- **Granular RBAC:** Strict owner gate plus per-sub-admin permissions (`upload`, `media`, `locks`, `broadcast`, `stats`, `tickets`, `settings`, `users`, `resellers`).
- **Analytics & System Health (`/health`):** Active/inactive/banned/blocked/left user metrics, time-windowed filters (24h to 1 year + custom windows), top downloaders/uploaders, DB latency, cache health, disk space, job queue counters, worker heartbeat, and error-log metrics.
- **429-Aware Broadcasts:** Chunked copy or forward broadcasts via background `JobQueue` with ETA reporting, cancellation, and completion summary.
- **UTM Campaign Links:** Create, track, and analyze referral/campaign links (`utm_<tag>`).
- **Ads System:** Text or media banners shown before or after file delivery.
- **Database Backup & Audit Logs:** Automated/manual DB backups (scrubbing transient cache/done jobs, respecting Telegram's 50 MB limit) and optional admin Log Group forwarding.
- **Anti-Spam & Ban Guard:** Tiered flooding protection (5-minute mute → automatic ban) with owner self-ban protection.

## 5. Community, Public Upload & Support (`PublicUpload`, `Tickets`)
- **Public Upload & VIP Quotas:** Allow regular users to submit files with daily quotas, VIP tier boosts, and optional moderator approval queue.
- **Support Tickets & Content Reports:** Categorized support/bug/report tickets with attachments, threaded user ↔ admin replies, and cross-user localized notifications (each participant receives messages in their own language and direction).
- **Direct Contact Form:** Forward user messages directly to admins with one-tap reply.

## 6. Infrastructure & Architecture
- **Zero External PHP Dependencies:** Runs on pure PHP 8.4/8.5 (`ext-pdo`, `ext-curl`, `ext-mbstring`, `ext-json`, `ext-zlib`) with built-in PSR-4 autoloader and optional Composer classmap optimization.
- **Clean Web-Root Security:** Only `public/webhook.php` is HTTP-accessible; fail-closed webhook secret and HTTP `CRON_KEY`, strict TLS verification, and proxy/token log redaction.
- **Dual Database & Tiered Caching:** Pure PDO supporting both MySQL 8 and SQLite, 14 idempotent migrations, and Redis / APCu / DB caching with Redis Circuit Breaker.
- **Hook-Based Plugins:** Drop custom plugins in `plugins/` without modifying core code.
