# Zolo POS Pro — Mandatory Engineering Rules

Applies to all human contributors and coding agents. Detailed foundation specifications live in `docs/zolo-pos-saas-foundation/` and policies/registries live in `docs/foundation/`.

- Standalone Zolo POS Pro only — do **not** integrate `zoloERP`.
- Do **not** add new restaurant features, AI integration, Swiggy, or Zomato integration until all SaaS foundation and validation gates pass.
- Never circumvent vendor licensing obligations.

## Architecture & Business Integrity
- Modular monolith: Controllers -> validated DTO/FormRequest -> authorization + tenant/entitlement -> domain actions/services -> scoped repositories -> database.
- No business logic in Blade/JS, no controller-to-controller calls, no circular dependencies.
- Use DB transactions for writes and `zolo_outbox_events` for side effects; no external HTTP calls inside long DB transactions.
- `tbl_companies.id` is the canonical tenant key. Every query (Eloquent, joins, raw SQL, reports, exports, jobs, cache, file access) must fail closed on missing tenant/outlet context.
- Never use `Super Admin` string checks, blanket admin shortcuts, or arbitrary `withoutGlobalScope` / `setExplicit` outside narrow allowlisted infrastructure/migration paths.
- Separate platform control plane (`platform` guard, `platform_users`) from tenant application (`ZoloUser`).
- Authoritative server computes prices, modifiers, discounts, taxes, stock, and totals using fixed decimal/minor units (`bcmath`).
- Never delete or overwrite completed financial history; never delete unsynchronised offline transactions.

## Security & CI Gates
- Verified compatible security-patched PHP 8.5+, Laravel 13, MySQL 8.4 LTS, Node LTS, and locked dependencies. Never use `--ignore-platform-reqs`, disabled TLS, or audit suppression.
- Argon2id passwords/PINs, mandatory MFA on platform guard, HttpOnly SameSite cookies, CSRF, explicit CORS, rate limits, SSRF/CSV-injection/upload defenses, redacted logs, and append-only audit logs.
- Every PR requires real MySQL 8.4 regression, isolation, concurrency, and Playwright browser tests, plus Pint, PHPStan, Composer/npm audit, and secret/container scanning.
- Never merge or push directly to `main`. Document all implementation evidence, blockers, and deviations.
