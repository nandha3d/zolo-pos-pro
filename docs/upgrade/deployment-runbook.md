# Zolo POS Pro — Production Deployment, Database & Cutover Runbook (Phase 7)

## 1. Runtime & System Requirements
- **PHP:** `8.5.x` (`bcmath`, `curl`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `zip`, `opcache` enabled, `expose_php=Off`, `display_errors=Off`).
- **Database:** MySQL `8.4 LTS` with `sql_mode="ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION"`, `innodb_strict_mode=ON`, `utf8mb4_unicode_ci`.
- **Web / Process:** Nginx + PHP-FPM, Supervisor-managed `php artisan queue:work --tries=3 --backoff=5,30,120`, private writable `storage/` outside webroot (`public/` only exposed).

## 2. Least-Privilege Database Grants
Create separate runtime and migration accounts rather than using `root`:
```sql
CREATE USER 'zolo_app'@'10.0.%' IDENTIFIED BY '<strong-random-secret>';
GRANT SELECT, INSERT, UPDATE, DELETE, LOCK TABLES ON zolo_pos.* TO 'zolo_app'@'10.0.%';

CREATE USER 'zolo_migrator'@'10.0.%' IDENTIFIED BY '<separate-migrator-secret>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, DROP ON zolo_pos.* TO 'zolo_migrator'@'10.0.%';
```

## 3. Environment & Secrets Rotation
- Set `APP_ENV=production`, `APP_DEBUG=false`, `LOG_CHANNEL=stack`, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`.
- Generate unique `APP_KEY` via `php artisan key:generate --show` stored in secret manager (Vault / KMS / SSM), never in Git.
- Rotate all legacy database passwords, SMTP credentials, Stripe/PayPal/Razorpay keys, and ZATCA secrets immediately at cutover.

## 4. PITR Backup & Verified Restore Procedure
1. Enable MySQL binary logging (`log_bin=ON`, `binlog_expire_logs_seconds=604800`) for Point-in-Time Recovery.
2. Take pre-cutover snapshot:
   `mysqldump --single-transaction --routines --triggers --set-gtid-purged=OFF zolo_pos > backup_pre_cutover.sql`
3. Verify restore periodically into staging DB and run:
   `php artisan zolo:reconcile --source=mysql --target=mysql_restore`

## 5. Legacy v7.8 In-Place Cutover Checklist
1. Quiesce legacy CodeIgniter web traffic (maintenance mode); verify active cashiers closed/synced offline queues.
2. Take full `mysqldump` snapshot + record checksums.
3. Run preflight: `php artisan zolo:schema:preflight`.
4. Adopt v7.8 schema non-destructively: `php artisan zolo:schema:adopt-legacy`.
5. Run upgrade migrations with manifest checksum verification: `php artisan zolo:upgrade --manifest=/path/to/release-manifest.json`.
6. Reconcile legacy vs Laravel schema/totals: `php artisan zolo:reconcile`.
7. Cache config/routes/views (`php artisan optimize`), start Supervisor queue workers, verify `GET /up` and `GET /api/v1/health`, and open traffic.

## 6. Rollback Plan
1. Stop Laravel FPM/queue workers immediately (`php artisan down`).
2. Restore pre-cutover `mysqldump` snapshot (or PITR binary log position before migration window).
3. Verify row counts and restore legacy v7.8 document root if cutover occurred mid-shift.
4. Inspect dead-letter queue after recovery via `php artisan zolo:queue:audit-failed`.
