// AUTO-GENERATED FROM resources/design-system/tokens.json — DO NOT EDIT MANUALLY
export const DESIGN_TOKENS = {
  "version": "1.0.0",
  "brand": "Zolo-POS- Pro",
  "color": {
    "primary": "#6d3be0",
    "primary-hover": "#5b2bc9",
    "primary-pressed": "#4a21ad",
    "on-primary": "#ffffff",
    "secondary": "#475569",
    "on-secondary": "#ffffff",
    "accent": "#7c3aed",
    "canvas": "#f8fafc",
    "surface": "#ffffff",
    "raised": "#ffffff",
    "subtle": "#f1f5f9",
    "overlay": "rgba(15, 23, 42, 0.55)",
    "inverse": "#0f172a",
    "text-default": "#0f172a",
    "text-muted": "#475569",
    "text-inverse": "#ffffff",
    "text-disabled": "#64748b",
    "text-link": "#5b2bc9",
    "border-default": "#cbd5e1",
    "border-strong": "#64748b",
    "border-divider": "#e2e8f0",
    "focus-ring": "#5b2bc9",
    "success": "#15803d",
    "success-bg": "#dcfce7",
    "success-border": "#86efac",
    "warning": "#b45309",
    "warning-bg": "#fef3c7",
    "warning-border": "#fcd34d",
    "danger": "#b91c1c",
    "danger-bg": "#fee2e2",
    "danger-border": "#fca5a5",
    "info": "#1d4ed8",
    "info-bg": "#dbeafe",
    "info-border": "#93c5fd",
    "order-new": "#1d4ed8",
    "order-preparing": "#b45309",
    "order-ready": "#15803d",
    "order-completed": "#475569",
    "order-cancelled": "#b91c1c",
    "offline": "#b91c1c",
    "sync-conflict": "#b45309"
  },
  "chart": {
    "series-1": "#6d3be0",
    "series-2": "#15803d",
    "series-3": "#1d4ed8",
    "series-4": "#b45309",
    "grid": "#e2e8f0",
    "axis": "#64748b"
  },
  "space": {
    "1": "0.25rem",
    "2": "0.5rem",
    "3": "0.75rem",
    "4": "1rem",
    "5": "1.25rem",
    "6": "1.5rem",
    "8": "2rem"
  },
  "radius": {
    "sm": "0.25rem",
    "control": "0.375rem",
    "card": "0.5rem",
    "lg": "0.75rem",
    "pill": "9999px"
  },
  "typography": {
    "font-sans": "system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
    "font-mono": "ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace",
    "size-xs": "0.75rem",
    "size-sm": "0.875rem",
    "size-base": "1rem",
    "size-lg": "1.125rem",
    "size-xl": "1.25rem",
    "line-normal": "1.5",
    "line-tight": "1.25"
  },
  "control": {
    "touch-min": "2.75rem",
    "focus-width": "2px",
    "focus-offset": "2px",
    "sidebar-width": "15.625rem"
  },
  "shadow": {
    "sm": "0 1px 2px 0 rgba(15, 23, 42, 0.06)",
    "md": "0 4px 6px -1px rgba(15, 23, 42, 0.1)"
  },
  "motion": {
    "fast": "120ms",
    "normal": "200ms",
    "easing": "cubic-bezier(0.2, 0, 0, 1)"
  }
} as const;

export function readCssToken(name: string): string {
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}
