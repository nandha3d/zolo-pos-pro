# UI Testing, Acceptance & Release Evidence (Developer 2)

- **Branch:** `fix/legacy-feature-parity`
- **Automated Gate Commands (All Executed & Passing on Head):**
  - `npm run lint:ui` (TypeScript Compiler AST + Blade + CSS governance, 0 violations)
  - `npm run check:theme` (20 themes light/dark + token parity + no raw colors/thick borders, 0 violations)
  - `npm run check:components` (Registry & provenance check, 0 violations)
  - `npm run check:parity` (Platform parity matrix CSV integrity, 0 violations)
  - `npm run typecheck` (`tsc --noEmit`, 0 errors)
  - `npm test` (`vitest run`: 7 files / 17 tests passed)
  - `npm run build` (Production Vite bundle across legacy adapters + Inertia React pages)
  - `npm run test:e2e` (Playwright live Laravel + MySQL + `@axe-core/playwright` matrix: 11 passed)
- **Full Evidence & Blockers Register:** See [release-evidence-index.md](../parity/release-evidence-index.md).
- **Physical / External Blockers:**
  1. **Physical Thermal Printer & Cash Drawer (`U12`):** `BLOCKED_HARDWARE` pending physical 58mm/80mm ESC/POS and RJ11 drawer verification.
  2. **Strict Manifest Sign-Off & Linux CI/Trivy/CodeQL:** Marked explicitly in `docs/parity/release-evidence-index.md` (`BLOCKED_MANIFEST_AND_OWNER` / `BLOCKED_ENV`).
