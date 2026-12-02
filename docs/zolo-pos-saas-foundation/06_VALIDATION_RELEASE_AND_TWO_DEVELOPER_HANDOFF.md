# F06 — integrated verification and release gate

Both developers cross-review. Freeze candidate SHA and image digest. Required CI and actual evidence on same candidate, not stale local output. Save sanitized reports in docs/foundation/evidence; reopen failed PRs. No invented test results.

## Test matrix
| Suite | Required evidence |
|---|---|
| Stack | exact compatible versions, stable locks, required CI green, no applicable high/critical advisory, tested scanned runtime image |
| Legacy migration | clean install and restored v7.8 upgrade; all tables classified, per-company/outlet counts/IDs/decimals/checksum, orphan checks, repeat idempotent, historic tax/invoice preserved |
| UI parity | review all 635 tracker rows, actual browser critical flows, approved deviations, desktop/tablet/mobile |
| Identity | CSRF, PIN/reset rate limit, role, tenant/outlet access, missing context, forged headers, platform MFA, revocation |
| Isolation | two tenants, three outlets, foreign IDs across CRUD/relations/bulk/report/export/public/job/cache/device; no foreign side effects |
| Financial | taxes, modifiers, discounts, split/merge, register, payments/refunds, no duplicate invoice/stock/payment; crash/retry and reconciliation |
| Kitchen/inventory | KOT routing, waiter/bar/display, stock, recipe, purchase, waste, transfer, production, cancellation |
| SaaS | onboarding, provision retries, quotas/races, plan versions, invoice/settlement, grace/restriction, existing customer migration and export |
| Platform | guard separation, MFA/invitation, approval/hash/expiry/no self approval, support consent/revoke, audit/redaction, actual metrics |
| Devices/offline | pair/revoke, lease expiry, crash/reload/reconnect, replay, switch tenant/user, legacy IndexedDB adoption, preserve pending data |
| Physical printing | real 58/80mm, A4, supported USB/LAN and target OS, KOT station, Tamil/English + existing languages, cash drawer if supported, offline/reprint |
| Recovery | backup restore, tenant-specific recovery into isolated DB, outbox/queue retry, forward repair, rollback drill |

## Test fixtures and workloads
Synthetic A (A1 cafe/A2 restaurant), B (B1 cafe), users/devices/roles and same local invoice numbers; active, trial, grace, restricted and suspended tenants. Test 1/5/20 cashiers, concurrent edits and counter sequences, at least 100 duplicate/reordered callbacks and 100 offline replays; assert exact totals and unchanged foreign rows. Worker A→exception→B→no context. Seed deterministic clocks/timezones; Playwright screenshots/traces for P0 journeys. Provider sandbox where approved plus deterministic negative tests at adapter boundary; no production secrets. Physical devices unavailable = BLOCKED. No claim of full parity until real flows pass.

## Performance and operations
Measure baseline and candidate on same workload/hardware: p50/p95/p99, SQL count, CPU/RAM, queue lag, locks, error rate, sync and print dispatch. Proposed targets p95 catalog <300ms, finalize <750ms excluding external network/hardware, agree with owner after baseline. Test noisy tenant isolation and quotas. Redacted metrics/correlation, alerts for failed webhooks, unauthorized scope attempts, duplicate events, migration/reconciliation drift, queue/device sync and capacity. Health/readiness distinguish degraded dependencies. Document on-call, incident response, key rotation and breach handling. Proposed RPO 15min/RTO 2h subject to infrastructure and restore test, not claimed SLA.

## Release
1. Verify vendor commercial licence, repository access, TLS/domain, privacy/accounting sign-off. Freeze SHA/images, encrypted DB/storage backup, restore in isolation, checksum. Verify secrets, APP_DEBUG=false, public root, trusted hosts, MFA, workers/scheduler. No legacy updater/installer accessible.
2. Staging clean install + adoption on deployment runtime; all required CI and physical tests, reconciliation, owner signs actual portal and POS. Zero unresolved P0/P1, no exception for tenant/payment/data-loss/auth. No production without hardware verification.
3. Controlled pilot outlet; drain/export old offline queues with verification, freeze writes as needed and record callback recovery window. Apply additive migrations with lock and reconciliation. Never reset APP_KEY or destroy data. Switch via protected CI. Rollback only if schema compatible; otherwise rehearsed forward repair/restore plus write replay, no blind destructive rollback.
4. Smoke actual login, billing, KOT, receipt, stock, scopes, platform MFA, entitlement, device lease and provider callbacks. Observe queue/errors/reconciliation before expansion. Stop and isolate on cross-tenant read, duplicate charge/stock, lost offline queue, failed reconciliation or outage. Preserve incident evidence.

## Handoff for each PR
Developer; topic branch; base/head SHA; files; migrations/ownership registry; test commands/results/CI URL; known blockers; security review; screenshots/trace; benchmark; rollback; contract changes; other developer review; owner acceptance. A publishes stable contracts first, B consumes them; merge via reviewed PR only. Both run final suite against same candidate on separate laptops. Owner signs G0/G2/G3/F06, confirms branch protection before release PR to main.
