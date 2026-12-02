# Theme Approval & Contrast Verification

**Source:** `resources/design-system/tokens.json` (`v1.0.0`)  
**Brand Base:** Derived from legacy `Zolo-POS- Pro` purple (`#8d5df3` in `userHome.php`), calibrated to `#6d3be0` (`primary`) and `#5b2bc9` (`primary-hover`) for WCAG 2.2 AA contrast.

| Role | Token | Value | Contrast vs Paired Surface | Status |
| :--- | :--- | :--- | :--- | :--- |
| Primary Button | `--z-color-primary` / `--z-color-on-primary` | `#6d3be0` / `#ffffff` | **6.18:1** (>= 4.5:1 AA) | Approved |
| Body Text | `--z-color-text-default` / `--z-color-canvas` | `#0f172a` / `#f8fafc` | **16.9:1** (>= 4.5:1 AA) | Approved |
| Muted Text | `--z-color-text-muted` / `--z-color-surface` | `#475569` / `#ffffff` | **7.58:1** (>= 4.5:1 AA) | Approved |
| Danger Badge/Btn | `--z-color-danger` / `#ffffff` | `#b91c1c` / `#ffffff` | **6.47:1** (>= 4.5:1 AA) | Approved |
| Success Badge/Btn | `--z-color-success` / `#ffffff` | `#15803d` / `#ffffff` | **5.02:1** (>= 4.5:1 AA) | Approved |
| Warning Text | `--z-color-warning` / `--z-color-warning-bg` | `#b45309` / `#fef3c7` | **4.63:1** (>= 4.5:1 AA) | Approved |

- Dark theme is intentionally **disabled** until a separate dark palette & contrast audit is approved.
- Reduced motion (`prefers-reduced-motion: reduce`) sets `--z-motion-fast: 0ms` and `--z-motion-normal: 0ms`.
