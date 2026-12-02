# Theme Approval & Contrast Verification

**Source:** `resources/design-system/tokens.json` (`v2.0.0`) + `resources/design-system/themes.json` (20 themes, Light & Dark modes)  
**Default Theme:** **Stitch Ember** (`stitch-ember`, Google Stitch POS design palette; `Sora` / `Spline Sans` / `Spline Sans Mono`).

| Role | Token | Light Value | Dark Value | Light Contrast | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| Primary Button | `--z-color-primary` / `--z-color-on-primary` | `#9B2F00` / `#FFFFFF` | `#FFB59D` / `#5D1800` | **7.73:1** (>= 4.5:1 AA) | Approved |
| Secondary Accent | `--z-color-secondary` / `--z-color-on-secondary` | `#006A63` / `#FFFFFF` | `#80D5CB` / `#003733` | **6.57:1** (>= 4.5:1 AA) | Approved |
| Tertiary Accent | `--z-color-tertiary` / `--z-color-on-tertiary` | `#0051AF` / `#FFFFFF` | `#ADC6FF` / `#002E69` | **7.86:1** (>= 4.5:1 AA) | Approved |
| Body Text | `--z-color-text-default` / `--z-color-canvas` | `#1F1B17` / `#FFF8F5` | `#EAE1DA` / `#17130F` | **16.2:1** (>= 4.5:1 AA) | Approved |
| Muted Text | `--z-color-text-muted` / `--z-color-surface` | `#59413A` / `#FFFFFF` | `#E1BFB5` / `#231F1B` | **9.41:1** (>= 4.5:1 AA) | Approved |
| Danger | `--z-color-danger` / `#FFFFFF` | `#BA1A1A` / `#FFFFFF` | `#FFB4AB` / `#690005` | **6.41:1** (>= 4.5:1 AA) | Approved |
| Success | `--z-color-success` / `#FFFFFF` | `#15803D` / `#FFFFFF` | `#15803D` / `#FFFFFF` | **5.02:1** (>= 4.5:1 AA) | Approved |
| Warning | `--z-color-warning` / `--z-color-warning-bg` | `#B45309` / `#FEF3C7` | `#B45309` / `#FEF3C7` | **4.63:1** (>= 4.5:1 AA) | Approved |

- All **20 themes** (`stitch-ember`, `royal-indigo`, `ocean-teal`, `forest-emerald`, `slate-graphite`, `saffron-spice`, `ruby-bistro`, `midnight-cobalt`, `espresso-gold`, `mint-fresh`, `terracotta-clay`, `nordic-frost`, `crimson-velvet`, `olive-garden`, `plum-noir`, `amber-harvest`, `cyan-wave`, `bronze-roast`, `steel-blue`, `charcoal-lime`) generate deterministic `[data-theme][data-mode="light|dark"]` rules in `resources/css/theme.generated.css`.
- Reduced motion (`prefers-reduced-motion: reduce`) sets `--z-motion-fast: 0ms` and `--z-motion-normal: 0ms`.
