# Postquily

Social feed, messaging, stickers, quests, and LamanKita dining-place integration built on PHP 8.1+ and SQLite3.

---

## Requirements

- **PHP 8.1+** (tested with PHP 8.3)
- PHP extensions: `sqlite3`, `gd`, `mbstring`, `openssl`, `curl`, `fileinfo`, `json`, `session`
- Web server: **Apache** (`mod_rewrite`, `mod_headers`, `mod_expires`) or PHP built-in server via `router.php`

---

## Setup

1. **Clone / copy the project** and create your runtime environment file:

   ```bash
   cp .env.example .env
   ```

2. **Fill in `.env`** with your real OAuth, SMTP/Resend, webhook, and bridge credentials (see [Environment Configuration](#environment-configuration)).

3. **Ensure writable runtime directories**:
   On startup, `includes/config.php` and `includes/stiker_config.php` automatically create `uploads/`, `stickers/`, and `storage/` (`0755`) if missing. Make sure the web server user has write permission to the project root (for SQLite WAL databases `data.db`, `stiker.db`, `analytic_data.db`) and those directories.

4. **Start locally (development / testing)**:

   ```bash
   php -S 127.0.0.1:8000 router.php
   ```

   For production Apache deployments, point the document root to the project directory with `AllowOverride All` enabled so `.htaccess` rules take effect.

5. **Database initialization & schema stamps**:
   - Schema DDL (`CREATE TABLE IF NOT EXISTS`, `addColumnIfMissing()`, and initial seed logic) runs **only once** per schema version and is gated by stamp files in `storage/`:
     - `storage/schema_v1.stamp` (`data.db`)
     - `storage/stiker_v1.stamp` (`stiker.db`)
     - `storage/analytics_v1.stamp` (`analytic_data.db`)
   - Before trusting a stamp file, initialization verifies that the corresponding SQLite file is non-empty and contains its core table.
   - To force re-running migrations on an existing database, remove the relevant `.stamp` file from `storage/`.
   - **Optional Superadmin Bootstrap**: Superadmin accounts are no longer hardcoded or overwritten per request. To create initial superadmin accounts during schema migration, set `ADMIN_BOOTSTRAP_USERS` (comma-separated `username:email` pairs) and `ADMIN_BOOTSTRAP_PASS` in `.env` before initialization. Existing users' passwords are never reset.

---

## Environment Configuration

All secrets and environment-specific settings live in `.env` (never committed to git) and are loaded via `loadEnvFile()` and `envValue()` in `includes/config.php`. Existing process/server environment variables take precedence over `.env`.

| Variable | Purpose |
| --- | --- |
| `APP_ENV` | Runtime environment (`production`, `development`, `testing`) |
| `SITE_URL` | Canonical base URL of the Postquily instance (e.g. `https://www.postquily.web.id`) |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Google OAuth 2.0 credentials |
| `GITHUB_CLIENT_ID`, `GITHUB_CLIENT_SECRET`, `GITHUB_REDIRECT_URI` | GitHub OAuth credentials |
| `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET`, `MICROSOFT_TENANT_ID`, `MICROSOFT_REDIRECT_URI` | Microsoft Entra / OAuth credentials |
| `RESEND_API_KEY` | Resend API key for transactional email / error reports |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_FROM_NAME` | SMTP mailer configuration (`SMTP_PASS` should be quoted if it contains spaces) |
| `SOCIABUZZ_WEBHOOK_TOKEN` | Shared webhook token verified by `hook_sociabuzz.php` |
| `BRIDGE_SHARED_SECRET` | Shared secret used for authenticated LamanKita bridge integration (`getBridgeSharedSecret()`) |
| `LAMANKITA_BRIDGE_DB` | Optional explicit path to the LamanKita SQLite bridge database |
| `LAMANKITA_ORDER_URL` | Optional base URL of the LamanKita Order service |
| `ADMIN_BOOTSTRAP_USERS`, `ADMIN_BOOTSTRAP_PASS` | Optional initial superadmin seeding during schema migration only |

---

## Security Architecture

- **Secret Management**: No OAuth client secrets, SMTP/Resend keys, webhook tokens, or admin passwords are stored in PHP source files. All credentials are read from environment / `.env`.
- **Session Hardening**: Session cookies are configured with `httponly = true`, `samesite = Lax`, and `secure = true` over HTTPS.
- **Central Auth, Method, & CSRF Guards (`includes/config.php`)**:
  - `generateCsrfToken()`, `getCsrfToken()`, `verifyCsrfToken()`, `csrfField()`
  - `jsonResponse(array $data, int $status = 200): never`
  - `requireAuthUser(): int` (returns `401` JSON if unauthenticated)
  - `requirePostMethod(): void` (returns `405` JSON for non-POST requests)
  - `requireCsrfRequest(?array $jsonPayload = null): void` (checks `$_POST['csrf_token']`, `X-CSRF-Token` header, or JSON payload `csrf_token`; returns `403` JSON on mismatch)
- **Rate Limiting**: `rateLimitCheck(SQLite3 $db, string $bucket, int $maxAttempts, int $windowSeconds): bool` and `rateLimitRecord(SQLite3 $db, string $bucket, int $windowSeconds): void` enforce sliding-window rate limits backed by the `rate_limits` table in `data.db`.
- **Webhook Verification**: `hook_sociabuzz.php` validates `SOCIABUZZ_WEBHOOK_TOKEN` using `hash_equals()` and fails closed (`403`) if the configured token is empty.
- **Router & `.htaccess` Access Controls**: Both `router.php` and `.htaccess` deny external HTTP access (`403 Forbidden`) to:
  - Sensitive directories: `includes/`, `storage/`, `tests/`
  - Sensitive files & extensions: `.env`, `.env.*`, `*.db*`, `*.sqlite*`, `*.log`, `*.json`, `*.py`, `*.bak`, `*.md`, `*.yml`, `*.yaml`, `*.lock`, `*.ini`, `error_log`, `ram.php`
  - PHP execution inside `uploads/` and `stickers/` (in `router.php`) and dot-files (except `/.well-known/`).

---

## LamanKita Bridge Setup

`includes/laman_bridge.php` connects Postquily with LamanKita dining places and share tracking using the following resolution order:

1. **Local SQLite Bridge (`discoverLamanBridgeDbPath`)**:
   - Checks `LAMANKITA_BRIDGE_DB` from the environment / `.env`, then the `lamankita_bridge_db` key in Postquily's `settings` table.
   - Falls back to scanning sibling directories for SQLite files containing both `dining_places` and `place_shares` tables.
2. **Remote HTTP API Fallback (`resolveLamanOrderBaseUrl`)**:
   - When no local bridge DB is present (e.g. separate domains/containers), uses `LAMANKITA_ORDER_URL` (or `lamankita_order_url` in `settings`, or `partner_apps.base_url`) to query `/api/bridge/places` and sync shares to `/api/bridge/shares`.
3. **Bridge Secret**:
   - Configure `BRIDGE_SHARED_SECRET` identically on both Postquily and LamanKita Order; access it in PHP via `getBridgeSharedSecret()`.

---

## Running Tests

### 1. PHP Syntax Check

Verify all PHP files parse cleanly:

```bash
find . -name '*.php' -not -path './uploads/*' -print0 | xargs -0 -n1 php -l
```

### 2. Automated Test Suite

If test scripts are present under `tests/`, run them from the repository root with PHP CLI (ensure the `sqlite3` PHP extension is enabled):

```bash
for t in tests/*.php; do php "$t"; done
```
