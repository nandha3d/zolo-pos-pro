# Zolo POS Pro — Developer 1 <-> Developer 2 API & View Contracts

This directory contains versioned contracts published by Developer 1 (Workstream A) before Developer 2 (Workstream B) integrates each vertical slice.

- **Correlation Header:** Every request receives `X-Request-Id` on response.
- **Idempotency Headers:** Mutation routes supporting offline replay accept `X-Idempotency-Key` (or `client_operation_id`) + `X-Device-Id`. Identical key + identical payload replays cached response (`X-Idempotent-Replay: true`); identical key + different payload returns `409 Conflict` (`IDEMPOTENCY_CONFLICT`).
- **Standard Error Envelope:**
  - `401`: `{"message": "Unauthenticated."}`
  - `403`: `{"message": "..."}`
  - `409`: `{"message": "...", "code": "IDEMPOTENCY_CONFLICT|REVISION_CONFLICT"}`
  - `422`: `{"message": "...", "errors": {...}}`
  - `500` (`APP_DEBUG=false`): `{"message": "Internal server error.", "correlation_id": "..."}`

Detailed contracts per slice are added alongside each module:
- `auth-settings.md` (A03)
- `pos-orders.md` (A04)
- `inventory-catalog.md` (A05)
- `payments-reports.md` (A06)
- `openapi.yaml` (A06)
