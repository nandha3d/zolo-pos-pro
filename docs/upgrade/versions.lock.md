# Zolo POS Pro — Version Freeze (`versions.lock.md`)

**Frozen:** 2026-12-01 (Developer 1 A02 Foundation), Updated 2026-12-02 (SaaS Foundation F00–F06)  
**Target Branch:** `foundation/saas` (branched from `upgrade/laravel13-pos`; never merged directly to `main`)

## 1. Runtime & Infrastructure Policy

| Component | Target Policy (Production / CI) | Measured Local Dev | Source / Notes |
|---|---|---|---|
| PHP | `8.5.13+` (8.5 security release line; 8.6 experimental CI lane only) | `8.5.13` NTS x64 (via EnvKit) | `composer.json` requires `^8.5`; `docker/php/Dockerfile` pins `php:8.5.13-fpm-bookworm`; `--ignore-platform-reqs` forbidden |
| Composer | `2.10.3` (2.x current stable) | `2.10.3` | Single root `composer.json` & `composer.lock`, `minimum-stability: stable` |
| Laravel Framework | `v13.45.0` (`^13.0`) | `v13.45.0` | Official Laravel 13 release line |
| MySQL | `8.4.13 LTS` (CI & Compose) | `8.4.4` Community (`127.0.0.1:3307`, EnvKit) | Strict SQL mode preserved (`ONLY_FULL_GROUP_BY` enabled) |
| Node.js | `24.23.0` (`package.json` LTS line) | `v24.22.1` | Owned by Frontend / Build pipeline |
| Vitest | `^5.1.2` | `5.1.2` | Upgraded to remediate tinypool / @vitest/mocker CVEs (`npm audit`: 0 vulns) |
| Nginx | `1.27-alpine` | N/A (CI/Docker) | `docker/nginx/Dockerfile` immutable web asset build |
| Valkey | `8.1-alpine` (optional queue/cache) | N/A | Database queue/cache supported by default |

## 2. Locked Composer Dependencies (`composer.lock`)

| Package | Locked Version | Purpose | Security Audit |
|---|---|---|---|
| `laravel/framework` | `v13.45.0` | Core framework | Clean (`composer audit`) |
| `guzzlehttp/guzzle` | `8.6.2` | Outbound HTTP client runtime | Clean (`composer audit`) |
| `laravel/sanctum` | `v4.5.0` | Scoped API & waiter/POS device tokens | Clean |
| `phpoffice/phpspreadsheet` | `5.12.0` | Excel/CSV import & export (replaces abandoned PHPExcel) | Clean |
| `chillerlan/php-qrcode` | `6.0.1` | Invoice & ZATCA QR generation (replaces `phpqrcode`) | Clean |
| `stripe/stripe-php` | `v23.1.0` | Stripe payment & webhook verification | Clean |
| `dompdf/dompdf` | `v3.1.6` | A4 & thermal PDF invoice/report generation | Clean |
| `larastan/larastan` (dev) | `v3.15.0` | Static analysis (Level 5) | Clean |
| `laravel/pint` (dev) | `v1.32.3` | Code style enforcement | Clean |
| `phpunit/phpunit` (dev) | `12.5.45` | Automated Unit, Feature & Contract tests | Clean |

## 3. Substituted Legacy Libraries (Unmaintained / Incompatible)

- `paypal/rest-api-sdk-php` (`1.14.0`) & `paypal/paypal-checkout-sdk` (`1.0.2`): Replaced by Laravel `Http` Orders v2 REST adapter + webhook signature verification (A06).
- `application/libraries/razorpay`: Replaced by Laravel `Http` Razorpay v1 REST + `X-Razorpay-Signature` HMAC-SHA256 adapter (A06).
- `main_script/Twilio` & `Textlocal.php`: Replaced by Laravel `Http` queued notification adapters (A06).
- `firebase/php-jwt` (`5.2.0`), `google/apiclient` (`2.7.0`), `phpseclib` (`2.0.28`): Removed obsolete nested vendor bundles; replaced by Sanctum/session auth, Laravel `Http`, and native OpenSSL/Sodium.
