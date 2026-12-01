# Developer 2 — Frontend, restaurant screens, offline mode and printing

Repository: `nandha3d/zolo-pos-pro`, baseline `9c6a2ca760c157da733934e728680f2dd0aa3978` (7.8). Read `00_SHARED_UPGRADE_COORDINATION.md` first. Work on branches targeting `upgrade/laravel13-pos`, not main. Standalone product. No redesign, removal or simplification of any working feature. Preserve current UI and workflows first, modernize assets behind them. Do not create a competing Laravel scaffold or edit backend routes/schema/Composer; agree contracts with Developer 1. No permanent legacy fallback.

## B01 — Baseline UI, device and asset audit (start immediately)

Run legacy application in isolated local environment with sanitized fixture shared with A. Do not expose old app on public network. Record all screens, roles, menu items, hidden/optional features, translations, desktop/mobile/tablet layouts, keyboard shortcuts, loading/error states, touch flows, real printer models, paper widths and connection types, browser/device versions. Capture screenshots at agreed resolutions (e.g. 1366x768, 1920x1080, 768x1024, 390x844), screen recordings for POS/kitchen actions, console/network traces redacted, receipt/KOT samples, offline queue/reconnect behavior. Capture actual response shapes from browser dev tools and map all AJAX calls to A's endpoint contract. Record timing on comparable hardware. Do not infer support from filenames alone.

Repository map (verified tree):

| Legacy path | Scope |
|---|---|
| `main_script/application/views/` | common/layout, userHome, auth, dashboard, master, sale, kitchen, waiter, frontend, frontend_dynamic, frontend_text, reports, register, purchase, inventory, production, transfer, waste, promotion, expense, printer, role, user, outlet, supplierPayment, customerDueReceive, attendance, plugin, updater and mail templates |
| `main_script/assets/POS/` | POS-specific CSS/JS; jQuery 3.3.1 and plugins |
| `main_script/assets/bower_components/`, `assets/plugins/`, `assets/dist/` | vendored browser packages, dashboard/legacy widgets; inspect actual versions |
| `main_script/assets/bootstrap/`, `jquery/`, `website/`, `landing/`, `pin_login/`, `invoices/` | public website, auth/PIN, receipts, styles and dependencies |
| `main_script/frequent_changing/` | `bar_panel`, `kitchen_panel`, `waiter_panel`, `table_design`, `reservation`, `frontend`, `newDesign`, JS/CSS; multiple independent copies of jQuery 3.3.1 and DataTables Bootstrap 4 adapter |
| `main_script/asset/` | excel/sample/plugin files, check import/export templates and public links |
| `main_script/images/`, `uploads/`, `qr_code/` | image, media and QR references; preserve legitimate files and paths safely |
| `main_script/print_server/` | independent `index.php`, `print.php`, `irestora_printer_server.php`, ESC/POS, Arabic I18N, jQuery 2.0.3 print bundle; actual connectivity protocol to be traced |
| `main_script/install/`, `updated_file/` | setup/upgrade screens and docs; A owns replacement provisioning; B preserves approved setup UX |

Inventory all `script/link` includes, inline JS, global variables, PHP-in-JS, assets loaded by plugins/AJAX, CSS overrides, fonts/icon licence, date picker/localization, charting, Select2, DataTables, barcode/QR, drag/drop table designer, POS scrolling/touch, image upload, printing. Include `assets`, `asset`, `frequent_changing`, print_server, installer; do not modernize only one directory. Build `docs/upgrade/frontend-inventory.csv`: path, library/version, owner/usage, page, direct/transitive, licence, CVE, replacement, visual risk, test. A owns overall dependency inventory. Record live browser storage keys, IndexedDB schemas, offline payload formats, service worker scope if any, cache invalidation and device IDs. Verify actual offline capability; vendor advertising or method names alone insufficient. Inspect local archive and documentation with A; record differences. Identify unused files via reference graph + runtime evidence before removal, not filename assumptions.

**B01 exit:** screenshot and video references (redacted), route/DOM contract, printer matrix, offline storage schema, UI feature inventory and browser baseline tests committed (docs/test only until A02). Publish feature-parity rows with A. No screenshot-only acceptance.

## B02 — Build toolchain and dependency migration

After A02 scaffold merges, rebase from latest integration. B owns `package.json`, npm lock, `vite.config.*`, `resources/`, browser tests, `public/assets/` and `tools/print-bridge/`. If A generated frontend placeholders, agree exact handoff; do not replace unrelated files. Node 26 active LTS latest security patch, npm exact version, Vite current stable Laravel-compatible, TS latest compatible stable, Bootstrap 5.3 patch, jQuery current supported compatible line. Validate official packages and peer constraints at freeze (shared versions.lock.md). jQuery 3.7.1+ patched compatible bridge only if necessary for plugins; move to current supported major when migration tests pass. No unqualified CDN dependencies, prerelease, wildcard lock, `npm audit fix --force`, or blanket disabling checks. Use `npm ci`, reproducible build, `npm ls`, `npm audit` and SBOM. Add dependency tests for compatibility; pin actual versions, no guess. If package abandoned, find maintained equivalent with same behavior, record migration; if absolutely needed fork audited source with explicit licence and maintenance plan, not hidden vulnerable bundle.

Create entrypoints e.g. `resources/js/{app,pos,kitchen,bar,waiter,customer-display,online-order,admin,table-designer}.ts`, CSS equivalents; map old paths via explicit asset manifest/redirect for legitimate static files. Use Laravel Vite Blade directives and fingerprinted files; keep third-party licences. Move first-party JS/CSS in small modules, preserve legacy global event compatibility temporarily via adapter, migrate inline handlers incrementally; no `eval`, unsafe `innerHTML` with untrusted values or PHP interpolation into JS. Use safe JSON serialization (`Js::from`), textContent, validated templates. Move vendor assets into npm packages; inventory all old copies including print_server and installer, remove from deploy artifact after proven replacement. Static public assets only; no executable PHP in public assets/uploads. Preserve original product image bytes/paths and local fonts where licensed; do not re-encode originals or break QR/invoice links. Only optimize derivative assets after visual/print tests.

Bootstrap migration: keep legacy CSS isolated per entrypoint while porting markup, grid, modals, dropdowns, tabs, forms, `data-bs-*`, collapse and focus handling; no two Bootstrap JS versions on same page. Update DataTables adapters to compatible Bootstrap, date/timepicker, Select2, charts, sliders, drag/drop, toast, icons and localization after tests. Do not globally replace class names or drop custom rules. Ensure RTL and multilingual text rendering, print CSS. CSP: remove inline JS/eval progressively, use nonce only where justified, test CSP report-only then enforce with A. CSRF token in forms/fetch headers, handle 419/401/403/409 and reconnect; no bypass. Use actual legacy payload formats where contracts require, avoid browser-calculated authoritative money. Asset cache busting and versioned service worker coordinated with offline migration.

Example once A's scaffold exists:

```bash
node --version
npm --version
npm ci
npm ls --all
npm audit
npm run build
npx playwright install --with-deps chromium firefox webkit
npx playwright test
```

Use Docker/WSL2 equivalent when Windows lacks dependencies. Ensure A integrates CI jobs from B's command contract. Production bundle excludes dev server, source maps if sensitive, legacy vendors, installer SQL/ZIP and documentation. Confirm Vite manifest references available files and no browser calls to old filesystem paths. Maintain visual diff baselines using stable fonts, clocks and fixture; dynamic areas masked only with reason.

**B02 exit:** locked clean build, page asset manifest, security audit and smoke tests; no broken assets, no console dependency errors. Each old bundle mapped and only proven unused packages excluded. Merge before broad view migration.

## B03 — Migrate all templates and shared UI

Convert CodeIgniter PHP views to Blade progressively by screen/vertical slice. `resources/views/layouts`, components for navigation, permission-aware menus, settings, form errors, tables, dialogs, alerts, loading indicators, print templates. Use `route()`/asset helpers with A's explicit route mappings; preserve old deep links, URL aliases and query filters as required. Convert `base_url`, `site_url`, `form_open`, session flash, `lang`, `get_instance`, and helper-dependent output to Blade/view models; A provides structured data. Do not embed direct DB queries or auth rules in view. Escape user strings, sanitize approved rich HTML, use server authorization on all actions. Translate all language dictionaries and placeholders; no hardcoded English replacement; preserve currency/date/time formatting. Keep legacy visible layout, white-label logo/colors, responsive behavior, tab order and keyboard shortcuts. Accessibility labels/contrast/focus fixes allowed when nonbreaking and documented.

Port screen groups in separate PRs: authentication/forgot password/PIN, dashboard/navigation, company/outlet/user/role/settings, catalog/menu/ingredients/modifier/combo/UOM, purchase/inventory/transfer/production/waste, expenses/dues/supplier payments, reports/export, promotions/delivery partner/currency, reservations/tables, SaaS plans/signup and customer website/self-order. Preserve disabled module flags, all dialogs, actions and reports; verify `Frontend_backup.php` unused with A before omission. Use mock contract fixtures only in test harness until A endpoints merge; production must never show fake success. A owns routes and business data; request missing fields via explicit contract changes rather than accessing legacy DB directly. Maintain feature-parity matrix row for each view and interaction.

**B03 exit:** every legitimate page accessible to appropriate roles, matching screenshots + working forms/API contract, no blank placeholders. Cross-tenant data never appears in client caches or DOM. Real A contract integrated before parity signoff.

## B04 — Restaurant POS, kitchen/bar/waiter, customer displays

Migrate high-risk interfaces in order, using legacy `application/views/sale`, `assets/POS`, `frequent_changing/{kitchen_panel,bar_panel,waiter_panel,table_design,reservation}`, `views/kitchen`, `views/waiter`, and public `frontend` templates. Map old event handlers, API calls and local storage; keep all features, not just checkout. Each flow tests success/error, keyboard and touch, two-device concurrency.

| Flow | Acceptance |
|---|---|
| Counter/POS | register opening, menu search/category, barcode if supported, cart, price, modifiers, combo, quantity/notes, discount/tax, customer selection, payment, receipt, register closing; exact old totals from server |
| Restaurant tables | drag layout and seating, area filters, reservations, occupancy, moving/merging/splitting orders, holds and resume; no stale or orphan tables |
| Kitchen/bar | per-station KOT, item/order status, cancellation, ready notification, reprint, multiple devices, sound/visual alerts; station and outlet scoped |
| Waiter | PIN/login, menus, table order, notes, order tracking, notifications, bill request, waiter API and existing app interoperability |
| Order modes | dine-in/takeaway/delivery, online and self-order, QR table flows, reservation, order success/status, old orders, customer panel |
| Payment | mixed, partial, due and supported provider flows, failed/retry/refund/cancel; verified server state, not browser redirect |
| Reports/register | date/outlet filter, print/export, daily reconciliation, denominations and existing close workflow |

Use fetch/AJAX wrapper with correlation, CSRF, typed payloads and appropriate timeout/error handling. Prevent double clicks but rely on A idempotency. Never generate success receipt before committed or explicitly recorded offline state. Display pending vs confirmed distinctly without changing accepted legacy workflow; do not hide error or quietly drop order. If server conflict show clear resolution, preserve local inputs and reload authoritative state; no overwriting newer order by stale UI. Integrate private Reverb channels only if A supplies verified authorization; preserve working polling until parity, deduplicate events, reconnect with snapshot, backoff and scope on outlet switch. No dependency on WebSocket for billing. Preserve menu shortcuts/fast search; measure actual touch/click latency, large menu scrolling and memory. Preserve customer display and order status polling without exposing private payment/PII. Map all UI states to A contract; backend remains authority for prices/taxes/stock.

**B04 exit:** R03–R06/R09/R12 complete browser coverage including actual A services, same receipts/totals, no workflow removal. Record timing and visual evidence.

## B05 — Offline POS and safe synchronisation

First characterize current offline implementation and storage: inspect JS, `Sale` sync/pull/push methods and browser state. Do not discard legacy localStorage/IndexedDB or pending sales during app upgrade. Coordinate A idempotent API before implementing queue. If functionality is missing or unreliable, document and implement explicit equivalent/recovery as agreed; no unsupported claim of offline capability.

Proposed durable design: IndexedDB stores tenant/outlet/device partitioned menu snapshot, pending operation journal and minimal receipt/order state; schema migrations with transaction and backward compatibility. No full card data, credentials or unneeded PII. Stable `operation_id` generated once (UUID), device identity, order local ID, server ID if known, version/revision, action, payload hash, created timestamp, attempts and status. Persist operation before acknowledging local action. Replay sequentially per order, dependency aware, exponential backoff with jitter for transient errors; permanent validation/permission conflicts go visible review, not endless retry. A returns original result for repeated identical key; different payload same key 409. Commit acknowledgment only after durable server write. Maintain mapping local/server IDs and invoice numbers; do not mint duplicate final invoice number or stock write. If offline numbering existed, preserve legally valid sequence with A agreement; distinguish provisional receipt. Handle process crash between server commit and client ack. Do not allow unsupported offline card/online payment as paid; retain appropriate pending state. Stale price/menu conflicts require explicit review rather than silent repricing.

Service worker only if needed for offline app shell; cache versioned static assets and scoped safe catalog, never authenticated API responses indiscriminately or customer/order PII. Never clear old caches/DB if pending journal exists; migrate versioned data safely, test browser update with pending orders. Use storage quota check, backup/recovery export protected and redacted if needed, warning before device logout or outlet switch with unsynced items. Avoid multi-tab double replay (Web Locks or lease with expiry plus server idempotency). Detect network by actual API, not navigator.onLine only. On reconnect resume and show pending/synced/conflict statuses, operator recovery and audit. No hidden fallback to legacy endpoint or lost orders after browser restart. Service worker updates coordinated; no forced reload mid-bill.

Tests: 10 offline sales plus hold/cancel/partial if supported, restart browser, refresh, two tabs, retry after server commit before ack, 500/timeout/401/409/422, stale menu, lost network during payment, duplicate event, partial sync, two outlets and user switch, storage quota, device clock skew, app version upgrade with backlog, real reconnect to kitchen/printer. Reconcile actual DB sales/payment/stock/KOT counts and totals, exactly once effect. Show operator recovery workflow. A/B cross-review offline contract, no clearing storage to make tests pass.

**B05 exit:** R07 with recorded actual offline and reconnect proof, no duplicate/missing orders or stock, outstanding unsynced order list visible. No production rollout until legacy offline queue is drained/migrated safely.

## B06 — Thermal printing, KOT, PDF and local print bridge

Audit `main_script/print_server/{index.php,print.php,irestora_printer_server.php}`, bundled ESC/POS, Arabic I18N, `application/libraries/Escpos.php`, `Printer.php`, `Printer_model`, sale/invoice views, all JS print triggers. Identify real supported USB/LAN/Bluetooth/serial/browser-print/OS methods (do not promise unsupported hardware). Preserve printer assignment, outlet/station routing, copies, paper width, logo, language/RTL, item modifiers/notes, cancel/reprint, cash drawer if supported, QR/barcode and receipt headers/tax details. Capture byte-level/normalized and physical samples on 58/80 mm where supported, A4/PDF, Tamil/English and Arabic or other configured locales. Retain all applicable existing integrations.

Prefer independent local bridge only where needed; no browser arbitrary filesystem/network access. Proposed `tools/print-bridge/` with current patched PHP/runtime or vetted supported bridge technology, its own manifest/lock if separately deployed, restricted localhost/private network listener, authenticated per-device/outlet token and origin allowlist, TLS where applicable. Pair authorized device, rotate/revoke token; no unauthenticated remote commands, raw shell, arbitrary printer address, SSRF or unbounded print jobs. Validate payload size/type and printer IDs, fixed allowlisted configured destinations; safe ESC/POS encoding with sanitized text. Never expose printer port on internet. OS-specific install steps for existing Windows/Linux devices, health/diagnostics, recovery and uninstall. Test physical hardware before switching. If no physical printer available mark release gate blocked, not passed.

A supplies canonical committed print job ID/outlet/order/station/type/revision/template data; persistent job queue and state pending/sent/confirmed/failed/unknown, per-station unique event key, explicit audited reprint creates distinct attempt with reason. Printing transport cannot always confirm physical paper; don't claim exactly-once physical print. If connection dies after send, mark unknown and allow operator check/reprint; never automatically duplicate blindly. Retry safe pre-send failures, display failed jobs and manual recovery; billing must not disappear due to print failure. Offline local print uses durable journal and clearly provisional status if relevant; reconcile upon sync without unintended duplicate ticket. Print CSS not affected by Bootstrap upgrades. Preserve legacy printing routes only through reviewed secure adapter, no old runtime exposed publicly. PDF generation A-owned, B validates rendering and download.

**B06 exit:** R06/R11 physical device matrix signed, sample receipts/KOT and reprint/cancel, disconnect/reconnect, two stations, non-Latin print, no unsafe print endpoint or old vulnerable JS deployed.

## B07 — Browser automation, visual regression, performance and security

Playwright suites in `tests/browser` (or agreed B-owned path). Use sanitized fixtures from A and reset via dedicated test DB commands with environment guard; never production. Run Chromium/Firefox/WebKit where relevant, actual Chrome/Edge and target tablet manual checks; stable fixtures and clock, trace/screenshots on failure with redaction. Create roles/outlets and seed orders via A's supported test helpers. Cover every feature parity row (not just happy path): permissions, invalid form, stock/price mismatch, CSRF/session expiry, ID substitution, XSS text display, conflict, network timeout, accessibility/keyboard/touch, file upload, payment sandbox, QR/public links, settings, receipt print, exports and translations. Do not mock API for integrated acceptance; mocks only unit/contract tests. Do not skip or mark flaky tests passed without remediation.

Performance baseline vs target on same device/data: initial load, menu asset count/size, p50/p95 cart response and order processing (separate server/print/provider), kitchen polling/reconnect, 5/10/20 user integration, large catalog/table layout, long cashier shift memory. Lazy-load non-POS plugins, route-specific assets, compress static content, use hashed caching, debounce search with correct cancellation, avoid repeated DOM/event binding and excessive polling. No removal of features or downgraded receipt/image quality to inflate score. Do not overcache private pages. Aim no p95 >10% regression, no first-party console errors or lost operations; use shared gates and actual evidence. Report metrics with exact hardware and test commit.

Security: Blade autoescaping, safe JS rendering, avoid injecting arbitrary HTML, safe URL allowlist, CSRF in browser forms/requests, cookies secure/HttpOnly by A, no tokens in URLs/localStorage where avoidable, no third-party tracker leaking restaurant/customer data, no broad CORS, payment redirects only verified destinations, CSP cooperation, scan old and new frontend bundles; npm audit high/critical fail unless demonstrably nonapplicable and approved. Avoid unsafe service worker caching. Scan print bridge and all deployable assets, remove vulnerable legacy copies from deployment after feature mapping, keep source baseline only outside webroot. Write browser setup and device troubleshooting guide.

**B07 exit:** CI integrates all browser suites with A's workflow, redacted traces, visual diffs, security scans, performance report and no ignored critical tests.

## B08 — Combined acceptance, rollout and handover

Rebase final branch to integration; rerun shared R01–R16 and every parity row. Verify old bookmarked routes, all roles, flags, language, settings, all devices/outlets and live sandbox payments. Test opening register → offline orders → kitchen → reconnect → refund → close register → reports → physical receipt. Compare with A's reconciled data. Rehearse deployment with real browser cache and pending queue; never clear browser data blindly. Coordinate drain or controlled migration of pending offline orders before switching. After cutover monitor user-visible errors, KOT queues and device failures; rollback plan must preserve pending journal and accepted server writes. No production launch if physical printing, data reconciliation or provider sandbox proof missing.

Publish `docs/upgrade/evidence/frontend.md`, frontend dependency and asset inventory, UI parity screenshots, test results/CI links, physical printer samples and matrix, offline queue/recovery proof, measured performance, known blockers and approved deviations, operational steps for support staff. Sign G4 with A, owner signs G5. No direct pushes to main.

## Required PR checklist (each)

- [ ] Latest integration base, no duplicate Laravel scaffold or shared file conflict.
- [ ] Legacy source view/script and route mapped, feature-parity row updated.
- [ ] Browser tests, screenshots and actual API integration evidence for changed workflow.
- [ ] npm lock/audit, no vulnerable legacy deployed copy or licence removal.
- [ ] No removed actions, changed calculations, fake success, hidden failures or lost local orders.
- [ ] Cross-review with A, device tests where applicable, rollback and cache migration plan.

See shared file for verified snapshot, authoritative version links and release gates. This upgrade does not include new Swiggy/Zomato integration; preserve existing delivery partner functionality and record future extension as separate project.
