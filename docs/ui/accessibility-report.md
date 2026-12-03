# Accessibility Report (WCAG 2.2 AA Target)

- **Contrast (`@axe-core/playwright` Verified):** All primary, semantic, badge, tab, and text/surface pairs across light and dark modes in `tokens.json`/`themes.json` verified via automated Axe scans on `/login`, `/dashboard`, `/sales`, `/suppliers`, `/reports`, `/settings`, and `/pos` (`0` critical/serious violations).
- **Touch Targets:** Operational controls in `resources/js/components/ui/button.tsx` (`touch`/`icon-touch` variants) and POS action/pane controls enforce `>= 44px` minimum height on mobile/POS touch viewports (verified via bounding-box measurement on `390x844`).
- **Focus & Keyboard:** `:focus-visible` rings map to `--ring` in `resources/css/react.css`; Radix Dialog/Sheet/Select primitives handle focus trapping, ARIA roles, and Escape close behavior.
- **Landmarks & Labels:** `MerchantShell`, `DataListPage`, `FormPage`, `ProgressBar`, and form controls (`FormField`, `Label`) associate accessible labels and semantic landmarks (`<header>`, `<nav>`, `<main>`).
- **RTL & Responsive Reflow:** Verified `390x844`, `768x1024`, `1440x900`, and `dir="rtl"` rendering on Playwright Chromium with zero horizontal overflow (`scrollWidth <= innerWidth + 2`).
