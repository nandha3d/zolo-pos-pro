---
trigger: glob
globs: "**/*.tsx, **/*.jsx, **/*.css, **/*.html"
description: "Modern UI/UX design system and component guidelines."
---

# UI & Design System Rules

- **Component Library:** Always use **shadcn/ui** components and **Lucide** icons. Do not build custom buttons, modals, inputs, or sidebars from scratch when a shadcn primitive exists.
- **Design Aesthetic:** Follow a clean, minimal SaaS design language (inspired by Linear, Vercel, and Stripe). Prioritize whitespace, clear typography hierarchy, and subtle 1px borders (`border-border/60`).
- **Banned Patterns:**
  - NEVER use thick left borders (`border-l-2`, `border-l-4`, or `border-left`) on rounded buttons, tabs, or sidebar items.
  - Avoid heavy drop shadows, generic dark-grey active boxes, or outdated admin-template styling.
- **Active States:** For active sidebar/navigation items, use a subtle tinted background (`bg-accent text-accent-foreground font-medium`) or a clean elevated pill (`bg-background shadow-xs border`).
