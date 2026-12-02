# Zolo POS Pro — feature parity recovery

Repository: nandha3d/zolo-pos-pro. Read-only audit, 2 December 2026.
Foundation baseline: 7b8882ba06eb389849faa26e0f4d5535ea4be165. UI baseline: c1291c86f1f7859aec38f672f23e0164282eb209. UI is five commits ahead, zero behind. Original reference: 9c6a2ca760c157da733934e728680f2dd0aa3978 (v7.8). Recheck refs before starting. Never modify main directly. No zoloERP integration or new business features.

## Why this work is necessary
Legacy `main_script/application/views/userHome.php` contains 151 distinct literal link targets extracted from lines 261–1200 (includes shortcuts, list/add pages and platform routes; not 151 independent features). Both new shells list only 16 flat links. The UI branch does not change web routes. Existing API methods are not full CRUD workflows. Reports service dispatches 36 keys but reports/index.blade.php shows three summary metrics. Do not claim feature parity based on previous CSV PASS labels, scaffold screenshots or API existence.

## Execution order and ownership
1. Both: freeze new features, capture original feature inventory and confirm branch heads. Create integration branch `fix/legacy-feature-parity` from latest foundation/saas and merge reviewed UI branch into it (not main). Retain the global design system and platform security. Resolve conflict ownership before editing. Never merge failing changes to production.
2. Developer 1: own backend, routes, domain services, migrations, permission/entitlement registries, API contracts and CI remediation. Developer 2: own templates, navigation presentation, screen flows, frontend and browser/device testing. Both agree on one feature manifest and route contracts before parallel implementation.
3. Implement a thin end-to-end vertical slice (supplier list/create/edit + purchase list/create/detail + report) before scaling out. Feature PRs target fix/legacy-feature-parity. Developer 1 owns API routes and web route registration; Developer 2 submits named route requirements and tests; no competing route files or independent token systems.
4. PR sequence: CI fixes; feature inventory/route manifest; supplier/purchase slice; catalog; inventory; finance; configuration/online ordering; reporting; remaining POS/KDS/retail workflows; security and real device validation. Cross-review every PR. Rebase/merge latest integration branch before new work.
5. Final PR to foundation/saas only after all required gates pass. Do not mark anything done based on menus appearing. Release to main is a separate approval.

## Definition of done
Every legacy feature mapped to modern route, controller, permission, entitlement, API, data and UI workflow; no orphan routes, no hidden required menus, no dummy data or placeholder screens, no accidental CRUD regressions. Explicit approved replacements for obsolete/insecure legacy actions (e.g. web updater), never blindly expose legacy PHP. Test all applicable desktop/mobile/tablet/POS workflows, including role denial, tenant isolation, expired subscription, offline recovery, actual receipt and KOT hardware. Preserve historical data and financial totals. Any unresolved blocker remains OPEN, not PASS. Original business features should not be removed simply because a new UI has been introduced.

Read 01 for backend, 02 for UI, 03 for CI and verification. No repository code was changed by this audit. Static source review is not runtime validation; local database, hardware and full legacy workflow execution are outstanding.
