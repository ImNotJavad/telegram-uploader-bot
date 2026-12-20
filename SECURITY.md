# Security Policy

## Supported Versions

| Version | Supported |
| ------- | --------- |
| `1.x`   | Yes       |

## Reporting a Vulnerability

Please **do not** open a public GitHub issue for security vulnerabilities.

Instead, report vulnerabilities privately via GitHub Security Advisories (**Security → Advisories → Report a vulnerability**) on this repository. Include:

- A clear description of the issue and potential impact
- Steps to reproduce or a minimal proof of concept
- Any suggested fix or mitigation

You can expect an initial acknowledgment within 72 hours.

## Built-In Security Guarantees

This project follows defense-in-depth defaults:

- **Clean Web-Root Isolation:** Only `public/webhook.php` is exposed to Nginx/Apache. Source code (`src/`), configuration (`config/`, `.env`), CLI scripts (`bin/`), migrations (`database/`), and runtime data (`storage/`) stay outside the HTTP document root.
- **Fail-Closed Webhook & Cron Auth:** `public/webhook.php` requires a valid `X-Telegram-Bot-Api-Secret-Token` derived from `INSTALL_KEY` (refusing requests if unset/default), and HTTP execution of `bin/cron.php` fails closed whenever `CRON_KEY` is empty.
- **Strict TLS Verification:** All outbound Telegram API and shortener HTTPS calls enforce certificate and hostname verification (`CURLOPT_SSL_VERIFYPEER`, `CURLOPT_SSL_VERIFYHOST => 2`) with an automatic fallback to `deploy/cacert.pem` when `php.ini` lacks `curl.cainfo`.
- **RBAC Enforcement:** Every admin command, callback, step handler, and instant-upload action is gated by owner or explicit sub-admin permission checks.
- **Secret Redaction:** `Logger` redacts bot tokens and embedded proxy credentials (`scheme://user:pass@host`) before writing logs.
- **SQL Injection & XSS Mitigation:** All database access uses parameterized Pure PDO queries, and user-supplied strings in HTML messages are escaped before rendering.

## Operator Best Practices

1. Never commit `.env`, `.env.live`, `*.sqlite`, or log files.
2. Restrict `.env` permissions on Linux servers (`chmod 600 .env`) and replace `INSTALL_KEY=CHANGE-ME` with a high-entropy secret.
3. Never expose `bin/poll.php` or development SQLite files on a public web server.
