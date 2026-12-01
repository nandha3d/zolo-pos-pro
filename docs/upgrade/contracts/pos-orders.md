# A04 Contract — POS, Orders, Kitchen, Register, Sync & ZATCA

## Authoritative Pricing & Idempotency
- Client submits `items[]`, optional `sub_total_discount_value`/`type`, `delivery_charge`, `tips_amount`, `order_type` (`1`=dine-in, `2`=takeaway, `3`=delivery), and optional `client_total_payable`.
- Server computes authoritative `bcmath` totals in `OrderCalculatorService`. Mismatches > `0.01` return `422`.
- All POS mutation routes honor `X-Idempotency-Key` + `X-Device-Id` (or `client_operation_id`): identical replay returns original JSON with `X-Idempotent-Replay: true`; payload mismatch returns `409 IDEMPOTENCY_CONFLICT`.
- Running order updates enforce `expected_revision` -> `409` on stale concurrent edits.

## Endpoints
- `GET /api/v1/pos/catalog`
- `POST /api/v1/pos/running-orders`
- `POST /api/v1/pos/sales` (atomic sale, locked unique `sale_no`, recipe/combo/modifier stock deduction, register update, `zolo_print_jobs` + `zolo_outbox_events`)
- `POST /api/v1/pos/sales/{saleId}/refund` & `DELETE /api/v1/pos/sales/{saleId}` (audited soft reversal)
- `POST /api/v1/pos/holds`, `POST /api/v1/pos/tables/move`, `POST /api/v1/pos/orders/merge`, `POST /api/v1/pos/orders/{id}/split`
- `GET /api/v1/pos/sales/{saleId}/invoice`, `POST /api/v1/pos/sales/{saleId}/reprint`, `POST /api/v1/pos/sales/{saleId}/zatca`
- `GET /api/v1/pos/sync/running-orders`, `POST /api/v1/pos/sync/offline-batch`
- `GET /api/v1/register/status`, `POST /api/v1/register/open`, `POST /api/v1/register/close`
- `GET /api/v1/kitchen/orders?kitchen_id=`, `POST /api/v1/kitchen/items/{detailId}/status`, `POST /api/v1/kitchen/orders/{id}/cancel`
- `POST /api/v1/ir-api/*` (Sanctum token required for all notification/outlet operations)
- `GET|POST /api/v1/public/self-order/{token}`, `GET /api/v1/public/invoice/{token}`, `GET /api/v1/public/order-status`, `POST /api/v1/public/reservations`
