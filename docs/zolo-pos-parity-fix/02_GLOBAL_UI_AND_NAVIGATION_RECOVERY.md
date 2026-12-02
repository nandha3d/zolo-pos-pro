# Developer 2 — full UI navigation and workflow recovery

Read 00, 01 and root AGENTS.md from UI branch. Use existing tokens/components, x-ui.*, x-patterns.*, x-layout.*. No AI UI, hardcoded colours or inline styles, raw popup/icon implementations, copied components or static business data. No alternate UI system. Preserve approved themes; do not invent new palette. Shared UI for desktop, mobile, tablet and applicable POS devices. Existing branch adds 20 themes and 10 POS layouts; retain approved options, validate against palette approval and actual behavior. Don't silently discard functionality to simplify layout.

## Central navigation
Current `resources/views/layouts/app.blade.php` on foundation and `resources/views/components/layout/app-shell.blade.php` on UI branch each use 16 entries. Replace duplicated arrays with one server-provided feature/navigation registry derived from the shared manifest. Each item: stable ID, translation key, icon registry key, named route, parent group, ordering, permission, entitlement, scope, applicable surface, availability status. Resolve active route patterns, breadcrumbs, expandable groups, search, keyboard interaction, mobile offcanvas and touch navigation from the same tree. Do not use Route::has as silent missing-feature filter: CI must fail for mandatory missing routes. In production hide unauthorized items (or explain allowed subscription lock using approved policy); never show dead links. A route existing is not permission. Both visible menu and direct URL must obey the same policies. Platform console has separate registry and guard. POS device navigation should be role/operation appropriate, not unrestricted access to administration; owner web features still available on mobile and authorized POS browsers.

## Proposed menu hierarchy (reconcile against full legacy inventory)
- Dashboard.
- Sales & POS: terminal, running/held orders, sales, refunds, registers, reservations, self/online orders, customer display.
- Kitchen: kitchen/bar display, waiter panel, station configuration.
- Menu & catalog: food menus/categories, ingredients/categories/units, modifiers, premade food, recipes, combos, promotions, barcode/imports.
- Purchases: suppliers, purchase list/add, supplier payments.
- Inventory: stock, food menu stock, alerts, adjustments, transfers, wastage, production.
- Customers: customer master, imports, due receipts, loyalty.
- Expenses: expense categories, expense history/add.
- Staff: users, roles/permissions, attendance, profile/PIN/password/language.
- Reports: sales, purchases, stock, financial, supplier/customer, kitchen, staff, audit (all verified report keys).
- Outlet & settings: outlets, areas, tables/layout, counters, printers, payment methods, denominations, currencies, tax, general/branding, delivery partners, messaging, online/QR settings, website content, plugins and approved replacements for obsolete update functionality.
- Subscription & devices: plans/current subscription, invoices/renewal, registered devices/pair/revoke, support consent. Keep platform management in separate portal.

Do not treat this proposed hierarchy as exhaustive. Preserve unique old behaviors even when reorganizing add/list links into one screen with create action. Include user-menu customization only where supported by normalized permissions. Legacy SaaS administration moves to isolated platform portal, not tenant sidebar.

## Reusable page patterns
Build or reuse page header, resource list with filters/pagination, responsive table/card list, form sections, inline field errors, detail view, confirmation dialog, audit timeline, totals summary, print/export actions, empty/loading/retry/offline/permission states. No fake data in production. Reuse a shared accessible dialog, icon and notification API; no duplicate CSS. Use route-generated URLs and typed API client. Keep focus and form values after errors; disable double submit and honor idempotency keys. Handle 401/403/409/422/429/network errors explicitly. Never retry financial mutation with a different operation ID. Ensure offline queues are never erased on navigation, logout or license expiry. Do not claim completion when only queued offline.

## Work order
1. Inventory old navigation/actions with Developer 1 and implement central registry renderer plus menu coverage test. No links to nonexistent placeholder pages.
2. Vertical slice: supplier create/edit/list, purchase form/list/detail, report filter/export; bind real APIs, data and permissions. Confirm server validation and exact totals.
3. Restore catalog, ingredient, recipes/modifier, premade food and promotions screens; purchase and stock workflows; customers, supplier payments, expenses; staff and configuration; all reports; online/QR and website management; actual POS/KDS actions. Coordinate contracts per feature before coding.
4. Test desktop 1440x900 and 1920x1080, tablet 768x1024 and landscape, POS 1024x600 and 1280x800, mobile 390x844 and 360px width; include real Android/iOS browsers where supported. Touch targets 44px operational controls, keyboard/focus, contrast WCAG 2.2 AA, RTL/localization, long labels and scroll. Hardware features use explicit supported printer fallback; no fake successful printing. Physical receipts, cash drawer, barcode and KOT evidence remain required where supported.

## Tests and delivery
Existing `docs/ui/platform-parity.csv` has only ten feature rows; extend to full feature manifest. `tests/browser/ui-design-system.spec.ts` uses synthetic page.setContent fixtures; keep as design unit checks, add real authenticated Laravel browser tests per feature and surface. Navigate by menus, not only direct goto. For each permitted role assert menu link, click, correct title, data, create/update where allowed, validation failure, persistence, actual report/export, and denied role direct URL + API. Test exact committed application with real fixture DB; do not use mock screenshots as business evidence. `npm run lint:ui`, check:theme, check:components, check:parity, typecheck, test, build, test:e2e. Enforce no missing route, no hardcoded UI, all applicable screens; no PASS without actual results. Record screenshots from live application only for final release evidence.
