# Zolo-POS- Pro — Shared AI Session Memory

This file is committed to the repository so **every developer and AI coding agent** (including collaborators after `git pull`) shares the exact same project context, architectural decisions, and session history.

> **Collaborator & AI Agent Protocol:**
> 1. **On `git pull` / Session Start:** Read `.ai/SESSION_MEMORY.md` and `AGENTS.md` before writing code.
> 2. **Recording Your Session:** Before pushing a milestone or PR, append a row to **Section 3 (Session Log)** and (if needed) add a dated entry in `.ai/sessions/` (e.g. `.ai/sessions/YYYY-MM-DD-<developer>.md`) so the entire team stays synced across machines and AI agents.

---

## 1. Current Architecture & Branch State
- **Product:** Standalone **Zolo-POS- Pro** (no `zoloERP`, no Envato/CodeCanyon purchase-code licensing, no AI UI widgets).
- **Backend:** Laravel 13 (`/api/v1/*` Sanctum + web CSRF routes, Argon2id, `bcmath` authoritative totals, `tbl_companies.id` tenant key, `foundation/saas` control plane).
- **Frontend:** Laravel Blade (`x-ui.*`, `x-patterns.*`, `x-layout.*`) + Vite + TypeScript + Bootstrap 5.3 + single-source tokens (`resources/design-system/tokens.json` + `themes.json` → `theme.generated.css` + `tokens.generated.ts`).
- **Offline & Printing:** Partitioned IndexedDB (`zolo_pos_offline`), `X-Idempotency-Key` + `X-Device-Id` replay to `/api/v1/pos/sync/offline-batch`, Remaining Sync Preview modal, and standalone `tools/print-bridge/` (`127.0.0.1` + `GS v 0` Arabic raster).

## 2. Design System: 20 Themes (Light & Dark) + 10 POS Layouts
- **Default Theme (`stitch-ember`):** Based on the Google Stitch POS design (`#9B2F00` primary, `#006A63` secondary, `#0051AF` tertiary, `#FFF8F5` warm surface, `#1F1B17` ink; Dark: `#FFB59D` primary, `#17130F` surface, `#EAE1DA` ink; `Sora` / `Spline Sans` / `Spline Sans Mono`).
- **20 Themes (`resources/design-system/themes.json`):** `stitch-ember`, `royal-indigo`, `ocean-teal`, `forest-emerald`, `slate-graphite`, `saffron-spice`, `ruby-bistro`, `midnight-cobalt`, `espresso-gold`, `mint-fresh`, `terracotta-clay`, `nordic-frost`, `crimson-velvet`, `olive-garden`, `plum-noir`, `amber-harvest`, `cyan-wave`, `bronze-roast`, `steel-blue`, `charcoal-lime` — each supporting `light` and `dark` modes via `[data-theme][data-mode]` and persisted in `localStorage` (`zolo_ui_theme`, `zolo_ui_mode`).
- **10 POS Layouts (`data-pos-layout` on `#pos-app-root`, persisted in `zolo_pos_layout`):**
  1. `stitch-3col` (Orders | Cart | Catalog)
  2. `classic-2col` (Cart Left | Catalog Right)
  3. `catalog-first` (Catalog Left | Cart Right)
  4. `compact-touch` (1024x600 Large Tiles)
  5. `wide-4col` (Orders | Cart | Catalog | Quick Keys)
  6. `bottom-dock` (Tablet Portrait Catalog + Sticky Cart Dock)
  7. `mobile-tabbed` (Mobile Single-Pane Switcher)
  8. `kiosk-grid` (Large Visual Grid + Compact Cart)
  9. `supermarket-scan` (Barcode Cart + Catalog + Quick Keys)
  10. `split-rail` (Orders Rail | Catalog | Cart)

## 3. Session Log (Append Chronologically)

| Date | Branch / Commit | Actor | Summary |
| :--- | :--- | :--- | :--- |
| 2026-12-01 | `main` (`ea288bc2`, `9c6a2ca7`) | Owner + AI | Rebranded to Zolo-POS- Pro, removed purchase-code licensing, fixed installer DB exceptions, configured local EnvKit MySQL (`zolopospro`). |
| 2026-12-01 | `upgrade/b02-frontend-pos` (`44ac83f0`, `e4fac74b`) | Dev 2 + AI | Implemented Vite/TS toolchain, offline IndexedDB sync queue, Remaining Sync Preview, Desktop Print Bridge (`tools/print-bridge/`). |
| 2026-12-02 | `main` (`1f273a64`) | Dev 1 + Dev 2 | Merged `upgrade/laravel13-pos` (`A01–A09` + `B01–B07`) into `main`. |
| 2026-12-02 | `ui/global-design-system` (`069ae8b7`, `9ad061b6`) | Dev 2 + AI | Built global design system (`tokens.json`), canonical `x-ui.*`/`x-patterns.*`/`x-layout.*` library, CI UI gates (`lint:ui`, `check:theme`, `check:components`, `check:parity`), removed AI UI, and merged `origin/foundation/saas`. |
| 2026-12-02 | `ui/global-design-system` (`c986f187`) | Dev 2 + AI | Adopted Google Stitch POS palette (`stitch-ember`), added 20 Light/Dark themes, 10 responsive POS layouts, and committed `.ai/SESSION_MEMORY.md` for team/agent continuity. |
| 2026-12-02 | `ui/global-design-system` | Dev 2 + AI | Added mobile-tabbed pane switching, `wide-4col` quick-keys pane, Stitch order-type/waiter/customer controls, collaborator session recording template, and full Chromium verification across all 20 themes & 10 layouts. |
| 2026-12-02 | `ui/global-design-system` | Owner + AI | Re-applied latest Stitch Ember UI (`c1291c86`) with Bootstrap CSS load-order & header-width fixes, `GetPosCatalogAction` plain-array caching, `<x-layout.app-shell>` fixes across all 16 routes, and live POS catalog/cart workspace wiring. |
| 2026-12-02 | `fix/legacy-feature-parity` | Owner + AI | Created `fix/legacy-feature-parity` integration branch from `foundation/saas` + `ui/global-design-system`; built central `NavigationRegistry`, Stitch light collapsible left sidebar/topbar/footer, upgraded Dashboard (Profile + live Recent Sales), implemented Vertical Slice 1 (`/suppliers`, `/purchases`, `/customers`, `/expenses`, 36-key `/reports/{reportKey}`), added `zolo:parity:check` & `docs/parity/feature-manifest.csv`, and fixed `vitest.config.ts` (`tests/Unit`) & `.github/workflows/ci.yml`. |
| 2026-12-02 | `fix/legacy-feature-parity` | Owner + AI | Recovered full operational web modules across Catalog/Promotions (`CatalogOperationsController`), Inventory Adjustments/Wastes/Transfers/Productions (`InventoryOperationsController`), Customer Dues/Supplier Payments/Expenses+Categories/Currencies (`FinanceOperationsController`), Outlets/Areas/Counters/Printers/Tables+QR/Users/Roles/Attendance/Register/Reservations (`WorkspaceAdminController`), Settings/DeliveryPartners/Plugins (`AppPageController`), interactive POS Hold/Modify/Details/Reprint/Invoice/Cancel & Kitchen/Bar/Waiter scripts, updated `NavigationRegistry` & reconciled `docs/parity/feature-manifest.csv` (`465 PARTIAL`, `389 MISSING`), verified via `FullParityModulesTest` + 15/15 Playwright E2E + local `zolo_test_foundation` MySQL dump/restore/rollback drill (`82` `tbl_*` / `140` total tables). |
