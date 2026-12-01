# Zolo POS Pro — A01 Backend, Runtime & Security Inventory

**Baseline Commit:** `9c6a2ca760c157da733934e728680f2dd0aa3978` (Version 7.8, CodeIgniter 3.1.6)
**Audit Date:** 2026-12-01

## 1. Measured Local & Legacy Runtime Environment

| Item | Measured Local Value | Legacy Reference / Finding |
|---|---|---|
| PHP CLI | `8.5.12` (NTS x64, Windows) | Target policy requires `8.5.13+` in Dockerfile/CI; local toolchain has all required extensions (`pdo_mysql`, `mbstring`, `curl`, `intl`, `openssl`, `dom`, `zip`, `gd`, `fileinfo`, `bcmath`, `tokenizer`, `sodium`, `ctype`, `iconv`, `session`, `sockets`) |
| Composer | `2.10.3` | Legacy CI3 had `composer_autoload = FALSE` and split vendor trees |
| MySQL | `8.4.4` Community Server (`127.0.0.1:3307`) | Target policy `8.4.13+ LTS` in Docker/CI; SQL mode `STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION` |
| Node.js | `v24.22.1` | Local Node 24 LTS; target Node 26 LTS pinned in CI/Docker |
| Docker | Not installed on local Windows host | Docker/Trivy build steps require CI runner or Docker-enabled host |
| Legacy CI Version | `3.1.6` (`main_script/system/core/CodeIgniter.php`) | App version `7.8` (`main_script/version`) |

## 2. First-Party Codebase Inventory

- **Controllers:** 55 files, **633 public methods** (excluding `__construct`).
- **Models:** 30 files.
- **Helpers:** `my_helper.php` (240,465 bytes, 293 functions), `zatca_helper.php` (1,915 bytes, 6 functions).
- **Hooks:** `Site_setting.php` (demo mode enforcement via `APPLICATION_MODE`).
- **Core:** `Cl_Controller.php` (globally strips `ONLY_FULL_GROUP_BY` from session `sql_mode`).
- **Languages:** `arabic` (1780 keys), `english` (1864 keys), `french` (1781 keys), `indonesian` (1842 keys), `spanish` (1781 keys).
- **`Frontend_backup.php` Verification:** Searched all non-vendor files in `main_script/` — **0 references found**. Proven unused backup copy of `Frontend.php`; marked `EXCLUDED_UNUSED` in `feature-parity.csv`.

### Controller Summary

| Controller | Domain | Methods | Size (bytes) | Security/Migration Flags |
|---|---|---:|---:|---|
| `Area.php` | Outlet | 3 | 6520 | `none` |
| `Attendance.php` | Identity | 4 | 8165 | `raw_db_query` |
| `Authentication.php` | Identity | 83 | 207466 | `raw_db_query, file_write_upload, shell_exec, legacy_hash, str_rot13` |
| `Counter.php` | Outlet | 4 | 7629 | `none` |
| `Customer.php` | Finance | 8 | 19233 | `file_write_upload, legacy_hash` |
| `Customer_due_receive.php` | Finance | 4 | 9405 | `none` |
| `Dashboard.php` | Reports | 5 | 15813 | `none` |
| `DeliveryPartner.php` | Orders | 4 | 7883 | `file_write_upload` |
| `Denomination.php` | Finance | 3 | 6027 | `none` |
| `Excelimport.php` | Catalog | 2 | 7621 | `file_write_upload` |
| `Expense.php` | Finance | 3 | 10021 | `none` |
| `ExpenseItems.php` | Finance | 3 | 6052 | `none` |
| `FoodMenu.php` | Catalog | 17 | 73878 | `raw_db_query, file_write_upload` |
| `FoodMenuCategory.php` | Catalog | 5 | 9044 | `file_write_upload` |
| `Frontend.php` | Orders | 51 | 92581 | `file_write_upload, legacy_hash, str_rot13` |
| `Frontend_backup.php` | LegacyUnused | 50 | 90391 | `file_write_upload, legacy_hash, str_rot13` |
| `IR_api.php` | Kitchen | 7 | 3524 | `none` |
| `Ingredient.php` | Catalog | 9 | 23885 | `raw_db_query, file_write_upload` |
| `IngredientCategory.php` | Catalog | 3 | 6308 | `none` |
| `Inventory.php` | Inventory | 5 | 7059 | `none` |
| `Inventory_adjustment.php` | Inventory | 5 | 10915 | `none` |
| `Kitchen.php` | Kitchen | 22 | 29103 | `none` |
| `Login.php` | Identity | 2 | 1728 | `str_rot13` |
| `Master.php` | Settings | 7 | 7588 | `raw_db_query` |
| `Modifier.php` | Catalog | 5 | 10042 | `none` |
| `MultipleCurrency.php` | Finance | 3 | 6075 | `none` |
| `Order.php` | Orders | 19 | 35108 | `raw_db_query, file_write_upload` |
| `Outlet.php` | Outlet | 4 | 36253 | `str_rot13, curl` |
| `POSChecker.php` | Orders | 3 | 8720 | `none` |
| `Payment.php` | Payments | 0 | 821 | `none` |
| `PaymentController.php` | Payments | 11 | 44954 | `none` |
| `PaymentMethod.php` | Payments | 4 | 6905 | `none` |
| `Plugin.php` | Settings | 2 | 3160 | `none` |
| `PreMadeFood.php` | Catalog | 12 | 30666 | `raw_db_query, file_write_upload` |
| `Printer.php` | Printing | 3 | 10364 | `none` |
| `Production.php` | Inventory | 7 | 13662 | `raw_db_query` |
| `Promotion.php` | Catalog | 3 | 10137 | `none` |
| `Purchase.php` | Inventory | 8 | 17446 | `raw_db_query` |
| `Register.php` | Finance | 5 | 16320 | `none` |
| `Report.php` | Reports | 37 | 70608 | `none` |
| `Role.php` | Identity | 4 | 11970 | `none` |
| `Sale.php` | Orders | 109 | 244518 | `raw_db_query, file_write_upload, shell_exec, legacy_hash` |
| `Setting.php` | Settings | 19 | 52092 | `raw_db_query, file_write_upload, str_rot13` |
| `Short_message_service.php` | Messaging | 3 | 8496 | `raw_db_query` |
| `Supplier.php` | Finance | 3 | 6628 | `none` |
| `SupplierPayment.php` | Finance | 4 | 8220 | `none` |
| `Table.php` | Outlet | 5 | 8199 | `none` |
| `Transfer.php` | Inventory | 5 | 19639 | `none` |
| `Unit.php` | Catalog | 3 | 5564 | `none` |
| `Update.php` | Settings | 8 | 19882 | `raw_db_query, file_write_upload, str_rot13, remote_or_url_fetch, curl, zip_archive` |
| `User.php` | Identity | 5 | 15095 | `legacy_hash, str_rot13` |
| `Waiter.php` | Kitchen | 16 | 13944 | `none` |
| `Waiter_app.php` | Kitchen | 5 | 17720 | `raw_db_query` |
| `Waste.php` | Inventory | 6 | 12993 | `none` |
| `WhiteLabel.php` | Settings | 3 | 7130 | `file_write_upload` |

## 3. Update Archive (`updated_file/update_code.zip`) Verification

Read-only `ZipArchive` audit performed in memory without extracting to web root:
- Total entries: **14957**
- Path traversal entries (`..` or leading slash): **0**
- Exact SHA-256 matches with `main_script/`: **13274**
- Files differing from `main_script/`: **683** (primarily `vendor/` composer build artifacts, `index.php`, `Sale.php` views, `Update.php`, `Zatca_invoice.php`, `zatca_config.php`)
- Files only in ZIP: **1** (`assets/color/images/Thumbs.db`)

## 4. Security Triage & Risk Register

| ID | Severity | Finding | Legacy Evidence | Laravel 13 Remediation |
|---|---|---|---|---|
| SEC-01 | Critical | Embedded sandbox/demo provider credentials & OAuth test credentials in `db.json` and public git history | `main_script/install/db.json` (`tbl_companies.payment_settings`, `smtp_details`, `sms_details`, `oauth_clients`, `oauth_users`) | Sanitize seeders; store secrets encrypted/in env vault; owner must rotate exposed keys & review repo visibility/licensing |
| SEC-02 | Critical | CSRF protection disabled, `cookie_secure=FALSE`, `cookie_httponly=FALSE`, weak `encryption_key='YQJsuB'` | `main_script/application/config/config.php#L332-L456` | Enable Laravel CSRF globally on web routes, `HttpOnly`/`Secure`/`SameSite=Lax`, per-env `APP_KEY` |
| SEC-03 | Critical | Unauthenticated `IR_api` REST endpoints allow notification enumeration/deletion and PIN brute-force | `main_script/application/controllers/IR_api.php` | Require Sanctum scoped bearer tokens, outlet authorization, and rate limiting |
| SEC-04 | Critical | Legacy MD5 password hashing + plaintext `login_pin` + direct SQL string interpolation in auth check | `Authentication_model.php#L62-L64,142-144`, `Waiter_api_model.php#L66` | Parameterized Eloquent/Query Builder; Argon2id rehash-on-login adapter; hashed PINs; lockout throttling |
| SEC-05 | High | Remote ZIP updater using `str_rot13` URL fetch (`base_url('/nffrgf/oyhrvzc/ERFG_NCV_HI.wfba')`), recursive overwrite/delete, `exec('getmac')` | `Update.php#L25-L26`, `Authentication.php#L2549,2909` | Replace with protected CLI `zolo:install`/`zolo:upgrade` + signed artifact manifest verification |
| SEC-06 | High | `unserialize()` call in REST format parser | `main_script/application/libraries/Format.php#L516` | Remove PHP `unserialize()` completely; use strict JSON parsing |
| SEC-07 | High | Client-supplied totals/prices/discounts trusted directly during order persistence | `Sale.php`, `PaymentController.php#L74-L90` | Authoritative server-side `OrderCalculatorService` (`bcmath`); reject mismatches with 422 |
| SEC-08 | High | Browser payment redirects & unverified callbacks can mark orders paid; abandoned `paypal-php-sdk` | `PaymentController.php#L19`, `Payment.php` | Server-side provider API verification + HMAC webhook signatures + unique `provider_event_id` replay store |
| SEC-09 | Medium | `Cl_Controller` disables `ONLY_FULL_GROUP_BY` globally; `db.json` uses MariaDB collation `utf8mb4_unicode_nopad_ci` | `Cl_Controller.php#L8`, `db.json` | Keep strict MySQL 8.4 SQL modes; rewrite ambiguous `GROUP BY` queries; normalize collation to `utf8mb4_unicode_ci` |
| SEC-10 | Medium | Web installer `install/install.php` in public tree; `update_sql.sql` missing `tbl_holds.sale_time` / `tbl_tables.table_type` mismatch with `db.json` | `main_script/install/`, `updated_file/update_sql.sql` | Remove installer from `public/`; include missing columns safely; block blind `update_sql.sql` replay on v7.8 |
| SEC-11 | Medium | `@exec($command)` in `Sale.php#L3156` and raw uploads under webroot | `Sale.php#L3156`, `main_script/uploads/` | Replace shell print calls with safe structured print jobs / isolated print bridge; store uploads outside `public/` |
