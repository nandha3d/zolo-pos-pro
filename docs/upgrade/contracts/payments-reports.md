# Phase 6 API Contracts — Payments, Reports, Exports, Messaging & CLI Installer

## Payment Gateways & Signed Webhooks
- `POST /api/v1/payments/checkout`: Creates Stripe/PayPal/Razorpay payment session using decrypted `tbl_companies.payment_settings`.
- `GET /api/v1/payments/return`: Queries authoritative webhook/gateway verification state (never marks paid from URL query flags).
- `POST /api/v1/payments/refund`: Issues provider refund and records audit log.
- `GET /api/v1/saas/plans`, `GET /api/v1/saas/payment-history`: SaaS plan catalog & renewal ledger.
- `POST /webhooks/{provider}/{company}` (`routes/webhooks.php`): Public signed webhooks (`stripe`, `paypal`, `razorpay`) with signature verification, tenant/amount/currency validation, and `zolo_payment_webhook_events` replay deduplication.

## Reports & Exports (`MySQL 8.4 ONLY_FULL_GROUP_BY`)
- `GET /api/v1/reports/{reportKey}`: Supports `json`, `csv` (formula-safe), `xlsx` (PhpSpreadsheet), and `pdf` (Dompdf `a4`/`80mm`/`58mm`, `?rtl=1` Arabic).
- `GET /api/v1/reports/sales/{saleId}/pdf`: Thermal/A4 invoice PDF.
- `GET /api/v1/exports/qr`: Renders `svg` or `png` QR codes via `chillerlan/php-qrcode`.

## Messaging
- `POST /api/v1/messaging/sms`: Dispatches Twilio/Textlocal SMS (sync or queued `SendSmsNotificationJob`), auditing errors without fake success.
- `POST /api/v1/messaging/invoice-email`: Sends per-company SMTP invoice emails (sync or queued `SendInvoiceEmailJob`).

## Installer & Updater
- `php artisan zolo:install`: One-time CLI setup (blocks re-execution once installed). Web `/install` routes removed.
- `php artisan zolo:upgrade`: Manifest SHA-256 verification and `update_sql.sql` blind replay guard.
- `GET /api/v1/system/update-status`: Super Admin read-only status (remote ZIP extraction permanently disabled).
