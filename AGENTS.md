# Zolo-POS- Pro Engineering Rules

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
