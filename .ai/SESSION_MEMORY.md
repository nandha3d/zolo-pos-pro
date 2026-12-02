# Zolo-POS- Pro — Shared AI Session Memory

This file is committed to the repository so **every developer and AI coding agent** (including collaborators after `git pull`) shares the exact same project context, architectural decisions, and session history.

> **Collaborator & AI Agent Protocol:**
> 1. **On `git pull` / Session Start:** Read `.ai/SESSION_MEMORY.md` and `AGENTS.md` before writing code.
> 2. **Recording Your Session:** Before pushing a milestone or PR, append a row to **Section 3 (Session Log)** and (if needed) add a dated entry in `.ai/sessions/` (e.g. `.ai/sessions/YYYY-MM-DD-<developer>.md`) so the entire team stays synced across machines and AI agents.

---

## 1. Current Architecture & Branch State
- **Product:** Standalone **Zolo-POS- Pro** (no `zoloERP`, no Envato/CodeCanyon purchase-code licensing, no AI UI widgets).
- **Backend:** Laravel 13 (`/api/v1/*` Sanctum + web CSRF routes, Argon2id, `bcmath` authoritative totals, `tbl_companies.id` tenant key, `foundation/saas` control plane).
- **Frontend:** Restored pre-redesign `origin/foundation/saas` Laravel Blade + Vite + TypeScript + Bootstrap 5.3 UI (`resources/views/layouts/app.blade.php`, `resources/views/layouts/pos.blade.php`). We will evolve POS UI screens incrementally on top of this upgraded Laravel 13 architecture.
- **Offline & Printing:** Partitioned IndexedDB (`zolo_pos_offline`), `X-Idempotency-Key` + `X-Device-Id` replay to `/api/v1/pos/sync/offline-batch`, Remaining Sync Preview modal, and standalone `tools/print-bridge/` (`127.0.0.1` + `GS v 0` Arabic raster).

## 2. UI Baseline Note
- The Stitch Ember design system, 20-theme switcher, and 10-layout POS prototype from `c986f187`–`c1291c86` remain preserved in git history (`c1291c86`) for reference, while active `HEAD` uses the clean `origin/foundation/saas` (`7b8882ba`) Bootstrap UI so all 16+ sidebar routes (`/dashboard`, `/pos`, `/catalog`, `/inventory`, `/reports`, `/outlets`, `/users`, `/register`, etc.) render without missing views.
- Note on local `zolopospro` database: `tbl_food_menus` and `tbl_food_menu_categories` currently have `0` rows from the clean `db.json` import; add menu items via **Catalog** or SQL/seeder to populate the POS grid.

## 3. Session Log (Append Chronologically)

| Date | Branch / Commit | Actor | Summary |
| :--- | :--- | :--- | :--- |
| 2026-12-01 | `main` (`ea288bc2`, `9c6a2ca7`) | Owner + AI | Rebranded to Zolo-POS- Pro, removed purchase-code licensing, fixed installer DB exceptions, configured local EnvKit MySQL (`zolopospro`). |
| 2026-12-01 | `upgrade/b02-frontend-pos` (`44ac83f0`, `e4fac74b`) | Dev 2 + AI | Implemented Vite/TS toolchain, offline IndexedDB sync queue, Remaining Sync Preview, Desktop Print Bridge (`tools/print-bridge/`). |
| 2026-12-02 | `main` (`1f273a64`) | Dev 1 + Dev 2 | Merged `upgrade/laravel13-pos` (`A01–A09` + `B01–B07`) into `main`. |
| 2026-12-02 | `ui/global-design-system` (`069ae8b7`, `9ad061b6`) | Dev 2 + AI | Built global design system (`tokens.json`), canonical `x-ui.*`/`x-patterns.*`/`x-layout.*` library, CI UI gates (`lint:ui`, `check:theme`, `check:components`, `check:parity`), removed AI UI, and merged `origin/foundation/saas`. |
| 2026-12-02 | `ui/global-design-system` (`c986f187`) | Dev 2 + AI | Adopted Google Stitch POS palette (`stitch-ember`), added 20 Light/Dark themes, 10 responsive POS layouts, and committed `.ai/SESSION_MEMORY.md` for team/agent continuity. |
| 2026-12-02 | `ui/global-design-system` | Dev 2 + AI | Added mobile-tabbed pane switching, `wide-4col` quick-keys pane, Stitch order-type/waiter/customer controls, collaborator session recording template, and full Chromium verification across all 20 themes & 10 layouts. |
| 2026-12-02 | `ui/global-design-system` | Owner + AI | Revoked Stitch/global-design-system UI changes back to `origin/foundation/saas` (`7b8882ba`) Laravel 13 UI; fixed `GetPosCatalogAction` plain-array caching and `layouts/pos.blade.php` Vite asset order; verified all 16 live routes (`HTTP 200`, 0 errors) on `https://zolopos.test`. |
