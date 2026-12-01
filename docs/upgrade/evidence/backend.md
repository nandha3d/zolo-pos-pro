# Backend Regression, Reconciliation, Recovery & Concurrency Evidence (Phase 8 / A08)

- **Environment:** Windows local verification host, PHP `8.5.12`, MySQL `8.4.4` (`ONLY_FULL_GROUP_BY`, `STRICT_TRANS_TABLES`, `NO_ZERO_IN_DATE`, `NO_ZERO_DATE`, `ERROR_FOR_DIVISION_BY_ZERO`, `NO_ENGINE_SUBSTITUTION`), Laravel `v13.44.1`.
- **Reconciliation Engine:** [ReconciliationService.php](file:///v:/pers/Freelance/zolo-pos-pro/app/Domain/Reconciliation/Services/ReconciliationService.php) and CLI `php artisan zolo:reconcile` ([ZoloReconcileCommand.php](file:///v:/pers/Freelance/zolo-pos-pro/app/Console/Commands/ZoloReconcileCommand.php)).

## 1. Legacy v7.8 In-Place Adoption & Idempotent Reconciliation Rehearsal
Executed isolated rehearsal against temporary MySQL 8.4 database `zolo_pos_rehearsal_adopt` loaded directly from `main_script/install/db.json` (with MariaDB collation `utf8mb4_unicode_nopad_ci` mapped to `utf8mb4_unicode_ci`):
1. `php artisan zolo:schema:preflight --connection=adopt_temp` -> exit `0`
2. `php artisan zolo:schema:adopt-legacy --connection=adopt_temp` -> exit `0`
3. `php artisan migrate --database=adopt_temp --force` (first run) -> exit `0`
4. `php artisan migrate --database=adopt_temp --force` (second idempotent replay) -> exit `0`
5. `ReconciliationService::reconcile('legacy_audit', 'adopt_temp')` comparing original `zolo_pos_legacy_audit` vs adopted target:
   - `reconcile_passed`: `true`
   - `table_count`: `89` (`tbl_*` + `oauth_*`)
   - `count_mismatches`: `0`
   - `checksum_mismatches`: `0`
   - `total_mismatches`: `0`
   - Orphan FK records (`sales_details_without_sale`, `sale_payments_without_sale`, `purchase_ingredients_without_purchase`, `menu_ingredients_without_menu`): `0` across all 4 checks.

## 2. Backup & Restore RTO Rehearsal (`mysqldump` -> Isolated Restore DB -> Reconcile)
Executed live `mysqldump --single-transaction --routines --triggers` of migrated + seeded `zolo_pos_laravel_dev` followed by full SQL restore into temporary `zolo_pos_rehearsal_restore` and full reconciliation:
- Dump duration: `3419.31 ms` (exit `0`, snapshot size `192,845` bytes)
- Restore duration (measured Recovery Time Objective, RTO): `6932.08 ms` (exit `0`)
- Post-restore `ReconciliationService::reconcile('mysql', 'restore_temp')`:
  - `reconcile_passed`: `true`
  - `table_count`: `89`
  - Orphan FK count: `0`

## 3. Multi-Process Concurrency Benchmark (Real MySQL 8.4 InnoDB Locks)
Parallel PHP worker OS processes (`proc_open`, 2 finalized `FinalizeSaleAction` transactions per worker, each with open register update, sequence locking via `tbl_outlets FOR UPDATE`, recipe ingredient consumption, and print/outbox writes):

| Parallel Workers | Total Ops | Succeeded | Errors | Wall Time (ms) | Throughput (ops/s) | p50 (ms) | p95 (ms) | p99 (ms) | Unique `sale_no` Total (Outlet 1) | Register `sale_paid_amount` Delta | Ingredient #1 Consumption Delta |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 5 | 10 | 10 | 0 | 712.78 | 14.03 | 148.76 | 164.98 | 164.98 | 11 (1 baseline + 10) | +118.00 (`10 * 11.80`) | +10.00 |
| 10 | 20 | 20 | 0 | 1139.77 | 17.55 | 252.10 | 350.41 | 350.41 | 21 (1 baseline + 20) | +236.00 (`20 * 11.80`) | +20.00 |
| 20 | 40 | 40 | 0 | 1783.05 | 22.43 | 378.22 | 564.14 | 590.21 | 41 (1 baseline + 40) | +472.00 (`40 * 11.80`) | +40.00 |

- Zero deadlocks, zero duplicate invoice numbers (`sale_no`), exact register & consumption conservation across all 3 concurrency levels.

## 4. Failure Injection & Dead-Letter Queue Recovery
Verified in [ReconciliationAndConcurrencyTest.php](file:///v:/pers/Freelance/zolo-pos-pro/tests/Feature/ReconciliationAndConcurrencyTest.php):
- Mid-transaction failure during multi-line `InventoryStockService::createPurchase` (second line referencing non-existent `ingredient_id = 999999`) rolled back header `tbl_purchase` and all line items completely, preserving identical pre-failure `tbl_purchase` row count and Outlet 1 stock balance.
- Simulated `SendSmsNotificationJob` HTTP 503 failure propagated exception cleanly and dead-letter visibility via `php artisan zolo:queue:audit-failed --json` reported exact failed job count and exception metadata.

## 5. SBOM & Dependency Vulnerability Summary
- Generated [sbom-laravel.json](file:///v:/pers/Freelance/zolo-pos-pro/docs/upgrade/sbom-laravel.json) directly from `composer.lock`: `126` components (runtime + dev), `0` advisories reported by `composer audit`.
