# Contributing to Telegram Uploader Bot

Thank you for your interest in contributing! Bug reports, documentation improvements, security audits, and pull requests are all welcome.

## Development Setup

1. Fork and clone the repository.
2. Ensure **PHP 8.4+** (with `curl`, `json`, `mbstring`, `pdo`, `pdo_sqlite`, `zlib`) is installed.
3. Run the offline QA suite before making changes:

```bash
composer validate --strict
php tests/lint.php
php -d extension=pdo_sqlite tests/check.php
php -d extension=pdo_sqlite tests/suite.php --reset
```

## Coding Standards

- Add `declare(strict_types=1);` to every PHP file.
- Follow the existing PSR-4 namespace layout (`Uploderbot\Core\*`, `Uploderbot\Modules\*`, `Uploderbot\Shared\*`, `Uploderbot\Plugins\*`).
- Keep **zero external PHP runtime dependencies** unless discussed in an issue first.
- Every callback route MUST call `answerCallback($ctx->callbackId())` to prevent hanging Telegram spinner states.
- Every admin/sub-admin route, callback, and interactive step MUST enforce owner or granular RBAC permission guards.
- Use parameterized PDO queries exclusively and escape dynamic text inserted into HTML Telegram messages.
- Keep `config/lang/en.php` and `config/lang/fa.php` in strict 1:1 key parity whenever adding or changing UI strings, and preserve Unicode Bidi RTL/LTR directionality via `Shared\Bidi`.

## Pull Request Checklist

- [ ] `php tests/lint.php` passes with zero errors
- [ ] `php -d extension=pdo_sqlite tests/check.php` passes (100% route/callback/step/i18n coverage)
- [ ] `php -d extension=pdo_sqlite tests/suite.php --reset` passes with zero failures
- [ ] New behavior or bug fixes include a corresponding Unit or Feature test in `tests/`
- [ ] No secrets, `.env*` files, SQLite databases, or log files are included
- [ ] Documentation (`README.md`, `README.fa.md`, `CHANGELOG.md`) is updated if user-facing behavior changed
