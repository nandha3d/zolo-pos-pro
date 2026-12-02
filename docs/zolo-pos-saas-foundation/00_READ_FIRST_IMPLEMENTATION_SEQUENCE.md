# Zolo POS Pro — SaaS foundation master implementation plan

**Scope:** standalone Zolo POS Pro only. Do not integrate zoloERP. Repository `nandha3d/zolo-pos-pro`; audited branch `upgrade/laravel13-pos`, commit `1dfe7db177107b8440e8617c1d00ac6d2a88de32` (2026-12-02). Read-only review; no code changes or execution performed by the reviewer. Re-fetch branch before coding; reconcile later changes against findings rather than blindly applying patches.

## Goal and binding decisions
- Preserve the entire v7.8 restaurant/retail product, including existing tax behaviour, historical IDs, invoices, payments, outlets, recipes, transfers, wastage, reports, QR orders, offline queues, printer support, regional settings and existing integrations. New features are out of scope until gates below pass.
- Laravel 13 modular monolith, existing Blade + Vite + TypeScript UI, MySQL 8.4 LTS; do not introduce a second ERP, microservices or a new UI framework during foundation work. Use the latest verified stable security patch on compatible PHP 8.5 line (branch currently pins 8.5.13); PHP 8.6 experimental until supported by dependencies. Verify actual upstream releases, image manifests and advisories at implementation time. Update lockfiles and document exact version/digest. No unsupported claims that a PHP patch prevents all hacks.
- Shared database, row-level company isolation initially; `tbl_companies.id` is canonical tenant key. No redundant tenant/company identity. Outlet is NOT tenant. A restaurant chain with multiple outlets is one tenant; unrelated franchise owners may be distinct tenants. Cross-tenant franchise reporting not included.
- Separate platform control plane (developer/operator portal) from tenant application. External partner developer API portal is a distinct restricted surface, initially disabled; no direct Swiggy/Zomato access assumed. Do not confuse internal developers with tenant super admins.
- Preserve existing legal/vendor license checks and obligations; verify commercial SaaS redistribution and repository access with owner. No license circumvention.

## Two-developer coordination
| PR | Owner | Scope | Must wait for |
|---|---|---|---|
| F00 | A | CI/runtime/deployment fixes | audit baseline |
| F01 | B | Web navigation, parity/e2e, offline and device checks | start parallel F00; merge after F00 |
| F02 | A | tenant registry, schema, normalized memberships, context and policy | F00 + F01 baseline evidence |
| F03 | A | scoped services, public tokens, idempotency, queues and storage | F02 |
| F04 | A | separate platform identity, subscriptions, entitlement, device APIs | F03 |
| F05 | B | portal UI, onboarding UI, device and offline UX | approved F02/F04 API contracts; can prototype using fixtures in tests only |
| F06 | A+B | integrated security, parity, load, recovery, release | all above |

A owns PHP app/domain, migrations, auth, routes/API contract, composer, CI, containers. B owns Blade, TS, CSS, npm, print bridge, browser fixtures/tests. A approves B's API contract requests; A owns route registration; B proposes view routes via a small reviewed separate PR. No concurrent lockfile editing. Both review security boundaries; no self-approval. Shared branch `foundation/saas` from approved upgraded head; topic branches `foundation/f00-ci`, etc. Never push directly to main or overwrite others' work. Open PRs to integration branch; release PR only after sign-off. Require branch rulesets on main and integration, required checks, dismissal of stale approvals, restricted force pushes, CODEOWNERS, environment approval. Repository admin applies settings; no assumption connector has permission.

## Start commands (each laptop)
```sh
git clone https://github.com/nandha3d/zolo-pos-pro.git
cd zolo-pos-pro
git fetch --all --prune
git switch upgrade/laravel13-pos
git pull --ff-only
git rev-parse HEAD
```
A coordinates creation of shared branch from audited/reconciled commit, then each dev checks it out and creates assigned topic branch. Use distinct local `.env`, databases, ports, printer tokens. Never copy live credentials or customer data to laptops. Use sanitized fixtures and reproducible Docker or documented equivalent. Verify backup and restore before any schema rehearsal. Never use `migrate:fresh` outside isolated disposable test DB.

## Files and gates
1. `01_UPGRADE_AUDIT_AND_REMEDIATION.md` — fix branch before claiming parity.
2. `02_MULTI_TENANCY_AND_DATA_ISOLATION.md` — A; mandatory boundary and migration design.
3. `03_DEVELOPER_PORTAL_AND_PLATFORM_CONTROL.md` — A backend, B UI.
4. `04_SUBSCRIPTIONS_ENTITLEMENTS_AND_DEVICE_LICENSING.md` — A backend, B UI.
5. `05_STRICT_ENGINEERING_SECURITY_RULES.md` — both; adopt as AGENTS.md plus enforceable checks.
6. `06_VALIDATION_RELEASE_AND_TWO_DEVELOPER_HANDOFF.md` — both; integrated release evidence.

No production customer onboarding before F03 and F04 pass; no production deployment before F06. No new integrations or AI feature work during this foundation. If existing code exposes real data, contain immediately rather than waiting for PR sequence. Deliver actual tests, screenshots, route maps, migration reports and CI URLs pinned to commit. Mark untested requirements BLOCKED; don't claim PASS on documentation alone.
