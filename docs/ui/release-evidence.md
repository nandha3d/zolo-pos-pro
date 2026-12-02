# UI Testing, Acceptance & Release Evidence

- **Branch:** `ui/global-design-system`
- **Automated Gate Commands:**
  - `npm run lint:ui`
  - `npm run check:theme`
  - `npm run check:components`
  - `npm run check:parity`
  - `npm run typecheck`
  - `npm test`
  - `npm run build`
  - `npm run test:e2e`
- **Blockers / Exclusions:**
  1. **Physical Thermal Printer Hardware (`U12`):** `tools/print-bridge/` ESC/POS and `GS v 0` raster output verified in Vitest; physical 58mm/80mm printer hardware sign-off marked `BLOCKED_HARDWARE` pending physical device access.
  2. **Authenticated Live Laravel Server E2E:** `vendor/` is not installed on this local Windows workstation; browser tests verify built Vite CSS/TS tokens, multi-viewport layout/touch targets, and Blade hygiene. Full authenticated Laravel E2E (`U01–U11`) requires `composer install` + migrated test DB in CI/staging.
