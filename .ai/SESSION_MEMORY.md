# Zolo-POS- Pro — Shared AI Session Memory

This file is committed to the repository so **every developer and AI coding agent** (including collaborators after `git pull`) shares the exact same project context, architectural decisions, and session history.

> **Agent Rule:** Read this file at the start of every session and append a concise entry to the Session Log below before ending a major milestone.

---

## 1. Current Architecture & Branch State
- **Product:** Standalone **Zolo-POS- Pro** (no `zoloERP`, no Envato/CodeCanyon purchase-code licensing, no AI UI widgets).
- **Backend:** Laravel 13 (`/api/v1/*` Sanctum + web CSRF routes, Argon2id, `bcmath` authoritative totals, `tbl_companies.id` tenant key, `foundation/saas` control plane).
- **Frontend:** Laravel Blade (`x-ui.*`, `x-patterns.*`, `x-layout.*`) + Vite + TypeScript + Bootstrap 5.3 + single-source tokens (`resources/design-system/tokens.json` → `theme.generated.css` + `tokens.generated.ts`).
- **Offline & Printing:** Partitioned IndexedDB (`zolo_pos_offline`), `X-Idempotency-Key` + `X-Device-Id` replay to `/api/v1/pos/sync/offline-batch`, Remaining Sync Preview modal, and standalone `tools/print-bridge/` (`127.0.0.1` + `GS v 0` Arabic raster).

## 2. Design System: 20 Themes (Light & Dark) + 10 POS Layouts
- **Default Theme (`stitch-ember`):** Based on the Google Stitch POS design (`#9B2F00` primary, `#006A63` secondary, `#0051AF` tertiary, `#FFF8F5` warm surface, `#1F1B17` ink; Dark: `#FFB59D` primary, `#17130F` surface, `#EAE1DA` ink; `Sora` / `Spline Sans` / `Spline Sans Mono`).
- **20 Themes:** `stitch-ember`, `royal-indigo`, `ocean-teal`, `forest-emerald`, `slate-graphite`, `saffron-spice`, `ruby-bistro`, `midnight-cobalt`, `espresso-gold`, `mint-fresh`, `terracotta-clay`, `nordic-frost`, `crimson-velvet`, `olive-garden`, `plum-noir`, `amber-harvest`, `cyan-wave`, `bronze-roast`, `steel-blue`, `charcoal-lime` — each supporting `light` and `dark` modes via `[data-theme][data-mode]`.
- **10 POS Layouts (`data-pos-layout`):** `stitch-3col`, `classic-2col`, `catalog-first`, `compact-touch`, `wide-4col`, `bottom-dock`, `mobile-tabbed`, `kiosk-grid`, `supermarket-scan`, `split-rail`.

## 3. Session Log (Append Chronologically)

| Date | Branch / Commit | Actor | Summary |
| :--- | :--- | :--- | :--- |
| 2026-12-01 | `main` (`ea288bc2`, `9c6a2ca7`) | Owner + AI | Rebranded to Zolo-POS- Pro, removed purchase-code licensing, fixed installer DB exceptions, configured local EnvKit MySQL (`zolopospro`). |
| 2026-12-01 | `upgrade/b02-frontend-pos` (`44ac83f0`, `e4fac74b`) | Dev 2 + AI | Implemented Vite/TS toolchain, offline IndexedDB sync queue, Remaining Sync Preview, Desktop Print Bridge (`tools/print-bridge/`). |
| 2026-12-02 | `main` (`1f273a64`) | Dev 1 + Dev 2 | Merged `upgrade/laravel13-pos` (`A01–A09` + `B01–B07`) into `main`. |
| 2026-12-02 | `ui/global-design-system` (`069ae8b7`, `9ad061b6`) | Dev 2 + AI | Built global design system (`tokens.json`), canonical `x-ui.*`/`x-patterns.*`/`x-layout.*` library, CI UI gates (`lint:ui`, `check:theme`, `check:components`, `check:parity`), removed AI UI, and merged `origin/foundation/saas`. |
| 2026-12-02 | `ui/global-design-system` | Dev 2 + AI | Adopted Google Stitch POS palette (`stitch-ember`), added 20 Light/Dark themes, 10 responsive POS screen layouts, and committed `.ai/SESSION_MEMORY.md` for team/agent continuity. |
