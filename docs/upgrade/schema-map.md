# Zolo POS Pro — A01 Database Schema Map (v7.8 -> MySQL 8.4)

Imported `main_script/install/db.json` into isolated MySQL `8.4.4` schema `zolo_pos_legacy_audit`.

## 1. Key Findings

- **Total Tables in `db.json`:** **89** (`oauth_*`: 7 tables, `tbl_*`: 82 tables).
- **MariaDB Collation Incompatibility (Confirmed):** `tbl_outlets.address` alter statement in `db.json` specifies `COLLATE utf8mb4_unicode_nopad_ci`, which MySQL 8.4 rejects (`ERROR 1273: Unknown collation`). Normalized to `utf8mb4_unicode_ci` for MySQL 8.4 compatibility.
- **Zero-Date Defaults:** `0` found in `db.json`.
- **`update_sql.sql` vs `db.json` Diff:** `update_sql.sql` contains 15 `CREATE TABLE` and 130 `ALTER TABLE` blocks for upgrading pre-7.8 versions. Two columns added via `AddColumnIfNotExists` in `update_sql.sql` are missing from `db.json`: **`tbl_tables.table_type`** and **`tbl_holds.sale_time`** (note: `Sale.php` lines 610 and 3350 actively write `sale_time` to `tbl_holds`). Both will be included in the canonical Laravel schema/additive migration.
- **Reserved-Word Columns (24):** All identifiers (especially `tbl_companies.precision`, `*.status`, `*.date`, `*.type`) must remain backticked in raw/Query Builder SQL.
- **Seeded Baseline Rows in `db.json`:** `tbl_access` (353), `tbl_time_zone` (424), `tbl_users` (8), `tbl_companies` (2), `tbl_outlets` (3), `tbl_payment_methods` (5), `tbl_denominations` (6), `tbl_pricing_plans` (3), `tbl_main_modules` (14), `tbl_customers` (1), `tbl_plugins` (1), `tbl_settings` (1), `oauth_clients` (1), `oauth_users` (1).

## 2. Complete Table Inventory

| Table | Engine | Collation | Columns | Rows (db.json) | Auto Increment |
|---|---|---|---:|---:|---|
| `oauth_access_tokens` | InnoDB | utf8mb4_unicode_ci | 5 | 0 | none |
| `oauth_authorization_codes` | InnoDB | utf8mb4_unicode_ci | 7 | 0 | none |
| `oauth_clients` | InnoDB | utf8mb4_unicode_ci | 6 | 1 | none |
| `oauth_jwt` | InnoDB | utf8mb4_unicode_ci | 3 | 0 | none |
| `oauth_refresh_tokens` | InnoDB | utf8mb4_unicode_ci | 5 | 0 | none |
| `oauth_scopes` | InnoDB | utf8mb4_unicode_ci | 2 | 0 | none |
| `oauth_users` | InnoDB | utf8mb4_unicode_ci | 7 | 1 | none |
| `tbl_access` | InnoDB | utf8mb4_unicode_ci | 7 | 353 | 372 |
| `tbl_areas` | InnoDB | utf8mb4_unicode_ci | 16 | 0 | 1 |
| `tbl_attendance` | InnoDB | utf8mb4_unicode_ci | 11 | 0 | 1 |
| `tbl_audit_logs` | InnoDB | utf8mb4_unicode_ci | 8 | 0 | 1 |
| `tbl_carts` | InnoDB | utf8mb4_unicode_ci | 11 | 0 | 1 |
| `tbl_combo_food_menus` | InnoDB | utf8mb4_unicode_ci | 8 | 0 | 1 |
| `tbl_companies` | InnoDB | utf8mb4_unicode_ci | 131 | 2 | 5 |
| `tbl_contacts` | InnoDB | utf8mb4_unicode_ci | 8 | 0 | 6 |
| `tbl_counters` | InnoDB | utf8mb4_unicode_ci | 10 | 0 | 1 |
| `tbl_customer_address` | InnoDB | utf8mb4_unicode_ci | 5 | 0 | 1 |
| `tbl_customer_due_receives` | InnoDB | utf8mb4_unicode_ci | 13 | 0 | 1 |
| `tbl_customers` | InnoDB | utf8mb4_unicode_ci | 19 | 1 | 98 |
| `tbl_delivery_partners` | InnoDB | utf8mb4_unicode_ci | 8 | 0 | 1 |
| `tbl_denominations` | InnoDB | utf8mb4_unicode_ci | 5 | 6 | 8 |
| `tbl_expense_items` | InnoDB | utf8mb4_unicode_ci | 6 | 0 | 1 |
| `tbl_expenses` | InnoDB | utf8mb4_unicode_ci | 12 | 0 | 1 |
| `tbl_explores` | InnoDB | utf8mb4_unicode_ci | 7 | 0 | 1 |
| `tbl_food_menu_categories` | InnoDB | utf8mb4_unicode_ci | 8 | 0 | 1 |
| `tbl_food_menu_ratings` | InnoDB | utf8mb4_unicode_ci | 6 | 0 | 1 |
| `tbl_food_menus` | InnoDB | utf8mb4_unicode_ci | 32 | 0 | 1 |
| `tbl_food_menus_ingredients` | InnoDB | utf8mb4_unicode_ci | 9 | 0 | 1 |
| `tbl_food_menus_modifiers` | InnoDB | utf8mb4_unicode_ci | 7 | 0 | 1 |
| `tbl_galleries` | InnoDB | utf8mb4_unicode_ci | 4 | 0 | 1 |
| `tbl_holds` | InnoDB | utf8mb4_unicode_ci | 80 | 0 | 1 |
| `tbl_holds_details` | InnoDB | utf8mb4_unicode_ci | 29 | 0 | 1 |
| `tbl_holds_details_modifiers` | InnoDB | utf8mb4_unicode_ci | 14 | 0 | 1 |
| `tbl_holds_table` | InnoDB | utf8mb4_unicode_ci | 8 | 0 | 1 |
| `tbl_ingredient_categories` | InnoDB | utf8mb4_unicode_ci | 6 | 0 | 1 |
| `tbl_ingredients` | InnoDB | utf8mb4_unicode_ci | 18 | 0 | 1 |
| `tbl_inventory_adjustment` | InnoDB | utf8mb4_unicode_ci | 8 | 0 | 1 |
| `tbl_inventory_adjustment_ingredients` | InnoDB | utf8mb4_unicode_ci | 7 | 0 | 1 |
| `tbl_kitchen_categories` | InnoDB | utf8mb4_unicode_ci | 6 | 0 | 1 |
| `tbl_kitchen_sales` | InnoDB | utf8mb4_unicode_ci | 80 | 0 | 1 |
| `tbl_kitchen_sales_details` | InnoDB | utf8mb4_unicode_ci | 30 | 0 | 1 |
| `tbl_kitchen_sales_details_modifiers` | InnoDB | utf8mb4_unicode_ci | 15 | 0 | 1 |
| `tbl_kitchens` | InnoDB | utf8mb4_unicode_ci | 7 | 0 | 1 |
| `tbl_main_modules` | InnoDB | utf8mb4_unicode_ci | 3 | 14 | 19 |
| `tbl_modifier_ingredients` | InnoDB | utf8mb4_unicode_ci | 9 | 0 | 1 |
| `tbl_modifiers` | InnoDB | utf8mb4_unicode_ci | 10 | 0 | 1 |
| `tbl_multiple_currencies` | InnoDB | utf8mb4_unicode_ci | 5 | 0 | 1 |
| `tbl_notification_bar_kitchen_panel` | InnoDB | utf8mb4_unicode_ci | 5 | 0 | 1 |
| `tbl_notifications` | InnoDB | utf8mb4_unicode_ci | 6 | 0 | 1 |
| `tbl_orders_table` | InnoDB | utf8mb4_unicode_ci | 8 | 0 | 1 |
| `tbl_outlets` | InnoDB | utf8mb4_unicode_ci | 26 | 3 | 5 |
| `tbl_payment_histories` | InnoDB | utf8mb4_unicode_ci | 8 | 0 | 1 |
| `tbl_payment_methods` | InnoDB | utf8mb4_unicode_ci | 8 | 5 | 57 |
| `tbl_plugins` | InnoDB | utf8mb4_unicode_ci | 10 | 1 | 2 |
| `tbl_premade_ingredients` | InnoDB | utf8mb4_unicode_ci | 9 | 0 | 1 |
| `tbl_pricing_plans` | InnoDB | utf8mb4_unicode_ci | 16 | 3 | 4 |
| `tbl_printers` | InnoDB | utf8mb4_unicode_ci | 16 | 0 | 1 |
| `tbl_production` | InnoDB | utf8mb4_unicode_ci | 7 | 0 | 1 |
| `tbl_production_ingredients` | InnoDB | utf8mb4_unicode_ci | 7 | 0 | 1 |
| `tbl_promotions` | InnoDB | utf8mb4_unicode_ci | 16 | 0 | 1 |
| `tbl_purchase` | InnoDB | utf8mb4_unicode_ci | 16 | 0 | 1 |
| `tbl_purchase_ingredients` | InnoDB | utf8mb4_unicode_ci | 9 | 0 | 1 |
| `tbl_register` | InnoDB | utf8mb4_unicode_ci | 19 | 0 | 1 |
| `tbl_reservations` | InnoDB | utf8mb4_unicode_ci | 15 | 0 | 1 |
| `tbl_role_access` | InnoDB | utf8mb4_unicode_ci | 5 | 0 | 1 |
| `tbl_roles` | InnoDB | utf8mb4_unicode_ci | 4 | 0 | 1 |
| `tbl_running_order_tables` | InnoDB | utf8mb4_unicode_ci | 8 | 0 | 1 |
| `tbl_running_orders` | InnoDB | utf8mb4_unicode_ci | 5 | 0 | 1 |
| `tbl_sale_consumptions` | InnoDB | utf8mb4_unicode_ci | 6 | 0 | 1 |
| `tbl_sale_consumptions_of_menus` | InnoDB | utf8mb4_unicode_ci | 13 | 0 | 1 |
| `tbl_sale_consumptions_of_modifiers_of_menus` | InnoDB | utf8mb4_unicode_ci | 11 | 0 | 1 |
| `tbl_sale_payments` | InnoDB | utf8mb4_unicode_ci | 15 | 0 | 1 |
| `tbl_sales` | InnoDB | utf8mb4_unicode_ci | 67 | 0 | 1 |
| `tbl_sales_details` | InnoDB | utf8mb4_unicode_ci | 28 | 0 | 1 |
| `tbl_sales_details_modifiers` | InnoDB | utf8mb4_unicode_ci | 12 | 0 | 1 |
| `tbl_sessions` | InnoDB | utf8mb4_unicode_ci | 4 | 0 | none |
| `tbl_settings` | InnoDB | utf8mb4_unicode_ci | 6 | 1 | 5 |
| `tbl_supplier_payments` | InnoDB | utf8mb4_unicode_ci | 11 | 0 | 1 |
| `tbl_suppliers` | InnoDB | utf8mb4_unicode_ci | 11 | 0 | 1 |
| `tbl_tables` | InnoDB | utf8mb4_unicode_ci | 11 | 0 | 1 |
| `tbl_time_zone` | InnoDB | utf8mb4_unicode_ci | 4 | 424 | 425 |
| `tbl_transfer` | InnoDB | utf8mb4_unicode_ci | 13 | 0 | 1 |
| `tbl_transfer_ingredients` | InnoDB | utf8mb4_unicode_ci | 16 | 0 | 1 |
| `tbl_transfer_received_ingredients` | InnoDB | utf8mb4_unicode_ci | 16 | 0 | 1 |
| `tbl_units` | InnoDB | utf8mb4_unicode_ci | 5 | 0 | 1 |
| `tbl_user_menu_access` | InnoDB | utf8mb4_unicode_ci | 3 | 0 | 1 |
| `tbl_users` | InnoDB | utf8mb4_unicode_ci | 24 | 8 | 47 |
| `tbl_waste_ingredients` | InnoDB | utf8mb4_unicode_ci | 8 | 0 | 1 |
| `tbl_wastes` | InnoDB | utf8mb4_unicode_ci | 11 | 0 | 1 |
