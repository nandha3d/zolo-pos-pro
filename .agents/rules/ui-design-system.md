---
trigger: glob
globs: "**/*.tsx, **/*.jsx, **/*.css, **/*.html"
description: "Modern UI/UX design system and component guidelines."
---

# UI & Design System Rules

- **Component Library:** Always use **shadcn/ui** components and **Lucide** icons. Do not build custom buttons, modals, inputs, or sidebars from scratch when a shadcn primitive exists.
- **Design Aesthetic:** Follow a clean, minimal SaaS design language (inspired by Linear, Vercel, and Stripe). Prioritize whitespace, clear typography hierarchy, and subtle 1px borders (`border-border/60`).
- **Banned Patterns:**
  - NEVER use thick left borders (`border-l-2`, `border-l-4`, or `border-left` / `border-inline-start >= 2px`) on rounded buttons, tabs, or sidebar items.
  - Avoid heavy drop shadows, generic dark-grey active boxes, inline `style=`, `<style>` tags in page views, arbitrary Tailwind color values, unapproved raw hex/RGB/HSL colors, `eval()`, unsafe `innerHTML`, or AI UI widgets/badges/chatbots.
- **Active States:** For active sidebar/navigation items, use a subtle tinted background (`bg-accent text-accent-foreground font-medium`) or a clean elevated pill (`bg-background shadow-xs border`).
- **Component & Token Integrity:**
  - One Zolo design system (`resources/design-system/tokens.json` + `themes.json`), bridged to `--z-*` CSS variables and shadcn tokens across desktop, mobile, tablet, POS, auth, public, and platform surfaces.
  - All React/shadcn primitives are source-owned under `resources/js/components/ui/` with recorded license/provenance in `docs/ui/registry-provenance.csv` and `docs/ui/component-registry.csv`; transitional Blade views must only use registered `x-ui.*`, `x-patterns.*`, and `x-layout.*` components.
  - Never create duplicate per-page UI primitives, import multiple icon packs, or rely on `--allow-open` as release evidence.
