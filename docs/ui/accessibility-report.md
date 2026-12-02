# Accessibility Report (WCAG 2.2 AA Target)

- **Contrast:** All primary, semantic, and text/surface pairs in `tokens.json` meet >= 4.5:1 contrast for normal text (`theme-approval.md`).
- **Touch Targets:** `.z-btn`, `.pos-header-bar .btn`, `.pos-footer-bar .btn`, `.pos-category-tab`, and `.pos-sync-badge` enforce `min-height: var(--z-control-touch-min)` (`2.75rem` / `44px`).
- **Focus & Keyboard:** `:focus-visible` outlines use `2px solid var(--z-color-focus-ring)` with `2px` offset; `resources/js/design-system/focus.ts` provides modal focus trapping and focus restoration.
- **Landmarks & Labels:** All shells (`app-shell`, `pos-shell`, `auth-shell`, `public-shell`) use semantic `<header>`, `<nav>`, `<main>`, and `<x-ui.field>` `for`/`id` associations.
- **RTL & Zoom:** `app-shell` and `pos-shell` bind `dir="{{ $rtl ? 'rtl' : 'ltr' }}"`; layouts avoid fixed-height clipping and support 200% zoom reflow.
