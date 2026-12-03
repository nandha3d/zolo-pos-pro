# Zolo POS Pro — Remediation & Release Evidence Index (Developer 2 + Shared Gates)

## Branch & Scope Summary

- **Working Branch:** `fix/legacy-feature-parity` (never merged/pushed to `main`; standalone Zolo POS Pro without `zoloERP` or AI UI).
- **Target UI Stack:** Inertia 3 + React 19 + Tailwind CSS v4 (`resources/css/react.css` bridged to `resources/design-system/tokens.json` & `themes.json`) + source-owned `@shadcn` Radix primitives (`resources/js/components/ui/`) + `lucide-react` single icon registry (`ZoloIcon`).
- **Completed Developer 2 Tracks:**
  - **R3–R6 UI Migration:** Migrated Auth (`Login`, `ForgotPassword`, `Signup`, `AccessDenied`, `SubscriptionLocked`), `Dashboard/Index`, `Reports/{Index,Show}` (all 36 report keys), `Suppliers/{Index,Form,Show}`, `Purchases/{Index,Create,Show}`, `Catalog/{Menus,Categories,Ingredients,Units,Modifiers,PreMadeFoods,Promotions}`, `Inventory/{StockOverview,Adjustments,Wastes,Transfers,Productions}`, `Finance/{Customers,CustomerDues,SupplierPayments,Expenses,CurrenciesMethods}`, `Settings/{Index,Subscription,Devices}`, `Platform/{Login,Mfa,Index}`, `Workspace/{Outlets,Tables,Users,Roles,Attendance,Register,Reservations}`, `Sales/Index`, `Stations/{Kitchen,Bar,Waiter}`, `Pos/{Index,CustomerDisplay}` (10 responsive POS layouts, offline IndexedDB queue & manual Sync Now modal replay), and `Public/OnlineOrder` (fail-closed storefront/QR lookup).
  - **R7 Strict AST UI Governance & WCAG 2.2 AA Matrix:**
    - Upgraded `scripts/lint-ui.mjs` to parse `.ts`/`.tsx` via TypeScript Compiler AST (`UI001`–`UI003`, `UI006`, `UI009`) rejecting raw HTML controls (`<button>/<input>/<select>/<textarea>`) in Pages/Patterns, inline `style={{...}}`, `border-l-2`/`border-l-4`/`border-left`, raw/arbitrary colors, `eval`/`innerHTML`/`dangerouslySetInnerHTML`, AI UI modules, direct `sweetalert2`, and expired exceptions.
    - Upgraded `scripts/check-theme.mjs` and `scripts/check-components.mjs` to validate all 20 themes (`light`/`dark`) and require bidirectional `docs/ui/component-registry.csv` + `docs/ui/registry-provenance.csv` registration for all React UI/pattern components.
    - Extended `app/Console/Commands/ZoloParityCheckCommand.php` to resolve `inertia:<Page>` and `.tsx` entrypoints in addition to Blade `view()`.
    - Added `tests/browser/ui-matrix.spec.ts` using `@axe-core/playwright` across Desktop (`1440x900`), Tablet (`768x1024`), Mobile (`390x844`), light/dark themes, RTL layout direction, and >= 44px POS touch targets.

## Verified Local Evidence (`zolo_dev2_test` Isolated MySQL Fixture)

- **UI Governance, TypeScript & Unit Suites:** `npm run lint:ui`, `npm run check:theme`, `npm run check:components`, `npm run check:parity`, `npm run typecheck`, `npm test` (Vitest 7 files / 17 tests), and `npm run build` executed cleanly against HEAD.
- **PHP Static Analysis & Security Audits:** `vendor/bin/pint --test`, `vendor/bin/phpstan analyse` (`0 errors`), `composer audit` (`0 advisories`), and `npm audit --audit-level=high` (`0 vulnerabilities`).
- **PHPUnit Feature & Unit Suite:** Executed against isolated `zolo_dev2_test` MySQL 8.0.45 (`71 / 73` passing, `1300` assertions, `0` failures; `2` multi-DB DDL tests require `CREATE DATABASE` grant — see blockers). JUnit output generated at `test-results/phpunit-junit.xml`.
- **Playwright Live E2E & Axe Accessibility Matrix (`--workers=1`):** Executed against live PHP 8.5.12 + `zolo_dev2_test` (`11 / 11` tests passing across `smoke.spec.ts`, `app-flow.spec.ts`, `parity.spec.ts`, and `ui-matrix.spec.ts` with `0` critical/serious Axe WCAG violations). JUnit output generated at `test-results/junit.xml`.
- **Local MySQL Backup, Wipe, Restore & Migration Rollback Drill (`zolo_dev2_test`):** Backed up `639,386` bytes via `mysqldump.exe`, dropped all `141` tables (`wiped=0`), restored `141` tables (`82` `tbl_*` tables, `1` `tbl_sales` row preserved), rolled back `2026_12_02_000006_create_zolo_document_sequences`, and re-migrated cleanly.

## Open Blockers (`BLOCKED` — Never Mark Passed)

1. **`BLOCKED_MANIFEST_AND_OWNER` — Strict `php artisan zolo:parity:check` (`PARTIAL: 465`, `MISSING: 389`, `IMPLEMENTED_VERIFIED: 0`):**
   `--allow-open` exits 0, but strict release mode (without `--allow-open`) fails until remaining sub-actions in `PARTIAL` rows (e.g., area edit/delete, staff admin attendance CRUD for other employees, legacy report filter-by-filter numerical sign-off, purchase reversal/printparity) are completed and owner provides formal `APPROVED_REPLACEMENT` / `NOT_APPLICABLE_APPROVED` sign-off in `docs/parity/feature-manifest.csv` for obsolete legacy CodeIgniter/installer/marketing entries.
2. **`BLOCKED_DB_PRIVILEGE_LOCAL` — 2 Multi-Database DDL PHPUnit Tests (`ReconciliationAndConcurrencyTest`, `SchemaAdoptionTest`):**
   Both require MySQL `CREATE DATABASE` privileges (`zolo_pos_recon_diff`, `zolo_pos_adopt_test`), returning `SQLSTATE[42000] 1044 Access denied` under non-root `zolopospro@127.0.0.1`; must pass in Linux CI `root` MySQL 8.4 service container.
3. **`BLOCKED_ENV` — Linux CI, Docker Image Builds, Trivy & CodeQL:**
   No local Docker daemon or WSL is available on Windows; clean Linux `npm ci`, container image startup, Trivy SBOM/FS scans, legacy lockfile findings disposition (`main_script/application/libraries/...`), and CodeQL must run on GitHub Actions.
4. **`BLOCKED_HARDWARE` — Physical POS Hardware Peripherals (`U12`):**
   `tools/print-bridge/` ESC/POS raster and bridge unit tests pass, while physical 58mm/80mm thermal receipt printers, KOT printers, RJ11 cash drawer kick, and physical barcode scanner workflows remain unverified pending device access.
5. **`BLOCKED_OWNER` — External Compliance & Production Operations:**
   Stripe credential revocation/git history disposition, immutable staging deployment & staging backup/rollback rehearsal, and D1 + D2 + Owner final sign-off remain pending owner action.
