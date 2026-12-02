# Zolo-POS- Pro — UI Design Decisions

1. **Single Token Source (`resources/design-system/tokens.json`):** Deterministic generator (`scripts/generate-theme.mjs`) outputs `resources/css/theme.generated.css` and `resources/js/design-system/tokens.generated.ts`. Bootstrap 5.3 variables (`--bs-primary`, `--bs-body-bg`, etc.) map directly to `--z-*` tokens.
2. **AI UI Removal (Explicit Scope Exception):** Per `00_UI_MASTER_PLAN_AND_PARALLEL_WORKSTREAM.md`, `ai-forecast-card.blade.php`, `ai-purchase-card.blade.php`, and `resources/js/dashboard/ai-widgets.ts` were removed from active UI render paths. Dashboard uses authoritative `x-patterns.metric-card` KPIs and Chart.js sales overview.
3. **Canonical Component Composition:** All screens compose `x-layout.*`, `x-patterns.*`, and `x-ui.*` primitives with strict prop allowlists; direct `<button>`, `<input>`, `<select>`, inline `style=`, and `<style>` tags in page views are blocked by `npm run lint:ui`.
4. **No Second Frontend Framework:** Retained Laravel Blade + Vite + TypeScript + Bootstrap 5.3 as specified.
