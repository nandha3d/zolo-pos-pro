# Zolo POS Pro — Dependency & Runtime Decisions

## 1. Deterministic `npm ci` Root-Cause & Resolution (R1)
- **Failure observed in CI Run `46896208708`:** `package.json` declared `"@types/node": "^25.5.0"`, whereas `package-lock.json` pinned `@types/node@26.6.11` and `undici-types@8.9.0`.
- **Resolution:** Regenerated lockfile resolution (`npm install --package-lock-only`) so `package-lock.json` pins `@types/node@25.9.12` and `undici-types@7.24.6` matching `package.json` (`^25.5.0`), verified across clean `npm ci` at repository root and in `tools/print-bridge`.
- **Node Engine Alignment:** GitHub Actions CI runs `node-version: "24"` LTS (`frontend-build`, `frontend-tests-windows`, `browser-e2e`). Local Windows workstation runs Node `v26.13.1`; dependencies avoid Node 26-only APIs or lockfile skew.

## 2. Print Bridge (`tools/print-bridge`)
- Separate Node workspace with committed `tools/print-bridge/package-lock.json`.
- Verified `npm ci`, `npm run typecheck`, `npm run build`, and `npm audit` (0 advisories) independently of root build.
- Windows startup/runbook, port `18181`, and ESC/POS physical hardware verification status documented separately (`docs/parity/release-evidence-index.md`); hardware print tests remain physically unexecuted until physical thermal hardware is attached.

## 3. Target Global Frontend Architecture (R3–R8)
- **Backend/Server Contract:** Laravel 13 + PHP 8.5 + MySQL 8.4 LTS + shared Domain Actions (`App\Domain\...`).
- **React UI Runtime Stack:**
  - `inertiajs/inertia-laravel` (`^3.8`) + `@inertiajs/react` (`^3.11`)
  - `react` & `react-dom` (`^19.3`)
  - `@vitejs/plugin-react` (`^6.3`) + `@tailwindcss/vite` (`^4.0`)
  - Source-owned `shadcn/ui` (Radix UI primitives) in `resources/js/components/ui/` generated via `shadcn` MCP / CLI inspection (no runtime remote registry fetches)
  - `lucide-react` as the single icon library
  - Curated MIT Origin UI pattern wrappers mapped to `tokens.json` / `themes.json` variables (`resources/css/react.css`)
  - `@axe-core/playwright` (`^4.14`) for automated WCAG 2.2 AA accessibility sweeps
- **Coexistence During Phased Migration:** Legacy Bootstrap Blade views remain scoped under `resources/css/app.css` while migrated Inertia/React pages load `resources/css/react.css` (`@import "tailwindcss";` + `@theme` bridge to `--z-*` tokens) with zero Tailwind Preflight leak onto Bootstrap pages.
