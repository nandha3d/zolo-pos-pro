# Platform Operations & Security Runbook

## 1. Initial Bootstrap & Operator Onboarding
1. Run `php artisan migrate --force`.
2. Create the initial Platform Owner (cannot run with default passwords; prompts interactively if `--password` omitted):
   ```bash
   php artisan platform:bootstrap-owner --email=owner@company.example --name="Root Operator"
   ```
3. Store the printed single-use recovery codes and TOTP provisioning secret offline immediately.
4. Additional operators MUST be invited via `/platform` Access Management (`POST /platform/api/v1/access/invitations`) and accept via time-limited single-use token + Argon2id password + mandatory MFA setup.
5. Do not re-run `platform:bootstrap-owner` unless break-glass recovery is authorized (`--break-glass --reason="..."`), which emits an immutable `platform_audit_events` record.

## 2. Two-Person Approvals
Sensitive mutations return HTTP `202` and require an independent second approver with `platform.approvals.approve`:
- `tenant.security_suspend` and `tenant.archive`
- `support.session_grant` (also requires explicit tenant consent or documented emergency legal basis)
- `billing.credit_adjustment`
- `platform.mfa_reset`
- `feature_flag.global_toggle`

Self-approval is enforced as HTTP `403`. Hash mismatches or expired requests (`>60m` default) are rejected with HTTP `409`.

## 3. Incident Containment
- **Compromised POS Device:** Revoke immediately via Platform `/platform/api/v1/devices/{uuid}/revoke` or Tenant `/api/v1/devices/{uuid}/revoke`. Revokes device credential and all active offline leases immediately on connected endpoints; offline caches stop accepting new sales when the `<=24h` Ed25519 lease expires and are quarantined on reconnect without discarding unsynced financial transactions.
- **Compromised Platform Operator:** Revoke sessions via `POST /platform/api/v1/access/users/{id}/revoke-sessions` (bumps `session_version`, invalidating active cookies immediately) and initiate two-person MFA reset.
- **Support Diagnostics:** Support sessions are read-only metadata, max 30 minutes, tenant-revocable anytime (`POST /api/v1/support-sessions/{uuid}/revoke`).

## 4. Physical & Local Release Verification Notes
- Desktop Print Bridge ESC/POS rendering, HMAC verification, nonce spool, and loopback allowlist run in Vitest (`tests/Unit/print-bridge.test.ts`). Physical thermal printer paper-feed and drawer-kick checks require attached hardware at release sign-off.
- Container image builds and Trivy scans execute in CI (`container-build` job in `.github/workflows/ci.yml`).
