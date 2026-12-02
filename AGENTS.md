# Zolo POS Pro — Mandatory Engineering Rules

Applies to all human contributors and coding agents. Detailed foundation specifications live in `docs/zolo-pos-saas-foundation/`, policies/registries live in `docs/foundation/`, and shared cross-session memory lives in `.ai/SESSION_MEMORY.md` (read before starting and update on milestones).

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

## Strict UI Engineering Rules (Supplement)

1. **One Global UI:** Use `resources/design-system/tokens.json` and generated `resources/css/theme.generated.css` + `resources/js/design-system/tokens.generated.ts`. No second design system or duplicate desktop/mobile logic.
2. **No AI UI:** No chatbot, copilot, AI widgets, speculative suggestions, AI badges, or AI-themed decoration in active screens.
3. **Templates Mandatory:** All buttons, inputs, selects, fields, modals, alerts, badges, cards, tables, and shells must use registered `x-ui.*`, `x-patterns.*`, and `x-layout.*` components.
4. **No Hardcoded UI:** No inline `style=`, `<style>` tags in page views, `eval()`, unsafe `innerHTML`, or direct `sweetalert2` imports outside `resources/js/design-system/`.
5. **Approved Theme Only:** No raw hex/RGB/HSL/named colors outside `resources/design-system/tokens.json` and `resources/css/theme.generated.css` (except documented entries in `docs/ui/ui-exceptions.json`).
6. **All Platforms:** New or changed features must support desktop, mobile, tablet, and applicable POS surfaces using the same authorized API.
7. **No Business/Security Regressions:** UI visibility is not authorization. Never bypass CSRF, tenant scope, auth, entitlements, or idempotency.
8. **Accessibility & Performance Mandatory:** Target WCAG 2.2 AA, 44x44 CSS px touch targets on operational controls, keyboard focus visibility, RTL, and reduced motion.

### Required UI Gate Commands
```sh
npm run lint:ui
npm run check:theme
npm run check:components
npm run check:parity
npm run typecheck
npm test
npm run build
npm run test:e2e
```

## UI & Design System Rules (`**/*.tsx, **/*.jsx, **/*.css, **/*.html`)

Applies to modern JSX/TSX/CSS/HTML UI components alongside [`.agents/rules/ui-design-system.md`](.agents/rules/ui-design-system.md):

- **Component Library:** Always use **shadcn/ui** components (`resources/js/components/ui/`) and **Lucide** icons (or registered `x-ui.*` / `x-patterns.*` / `x-layout.*` Blade templates while transitioning). Do not build custom buttons, modals, inputs, or sidebars from scratch when a global primitive exists.
- **Design Aesthetic:** Follow a clean, minimal SaaS design language (inspired by Linear, Vercel, and Stripe). Prioritize whitespace, clear typography hierarchy, and subtle 1px borders (`border-border/60`), mapped strictly to `resources/design-system/tokens.json` and `themes.json`.
- **Banned Patterns:**
  - NEVER use thick left borders (`border-l-2`, `border-l-4`, `border-left`, or `border-inline-start >= 2px`) on rounded buttons, tabs, or sidebar items.
  - Avoid heavy drop shadows, generic dark-grey active boxes, inline styling, raw/arbitrary colors, demo business data, or outdated admin-template styling.
- **Active States:** For active sidebar/navigation items, use a subtle tinted background (`bg-accent text-accent-foreground font-medium`) or a clean elevated pill (`bg-background shadow-xs border`).
- **Verification & Parity Discipline:**
  - Controllers must delegate mutations/queries to shared domain Actions/Services (`App\Domain\...`); no direct business DB writes or float currency math in HTTP controllers.
  - `php artisan zolo:parity:check --allow-open` is progress tracking only, never a release pass. Release closure requires clean Linux/Windows `npm ci`, Composer lock install, strict `zolo:parity:check` without unapproved gaps, same-SHA JUnit/Playwright/axe/device-matrix evidence, and explicit `BLOCKED` documentation for any unverified physical hardware or owner-only credential/approval step.
