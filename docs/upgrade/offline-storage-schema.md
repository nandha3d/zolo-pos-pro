# B01 — Offline Storage & Sync Schema (`pos_script_v7.3.js`)

Audited from `main_script/frequent_changing/js/pos_script_v7.3.js` (lines 245–15450).

## 1. IndexedDB Database: `irestora_plus` (Version `1`)

| Object Store | `keyPath` | `autoIncrement` | Purpose |
| :--- | :--- | :--- | :--- |
| `sales` | `sales_id` | `true` | Offline/pending sales queued with `online_push: 0` when network/server fails or `is_offline_system` is active |
| `future_sales` | `sales_id` | `true` | Scheduled / future orders stored locally |
| `recent_sales` | `sales_id` | `true` | Recently closed orders cached for quick reprint/reference |
| `order_tables` | `sales_id` | `true` | Table assignment metadata for offline/running orders |
| `invoice_date_table` | `sales_id` | `true` | Invoice date tracking table |

## 2. `localStorage` Keys

| Key | Purpose |
| :--- | :--- |
| `invoice_date_value` | Tracks current business date (`today_date`) to reset daily invoice counter |
| `invoice_counter_value` | Sequential daily offline invoice counter (incremented per sale) |
| `last_sale_id` | Last completed `sale_no` |
| `last_sale_id_split` | Last `sale_no` for split-bill flow |
| `kot_invoice` | JSON array of KOT item snapshots used to diff kitchen/bar additions |

## 3. Observed Limitations (To Fix in B05)
1. **No Tenant/Outlet/Device Partitioning:** `irestora_plus` is global per origin; switching outlets or users on the same browser can mix pending queues.
2. **No Multi-Tab Lock:** Multiple open POS tabs can read and replay the same `sales` cursor concurrently.
3. **No Idempotency Key (`operation_id`):** Retrying after a timeout or server-commit-before-ack can create duplicate sales.
4. **No Pending Data Preview UI:** Header only shows count, not individual pending orders or sync errors.
5. **Migration Requirement:** On Laravel 13 rollout (`zolo_pos_offline`), inspect and drain/migrate any pending `irestora_plus` records before retiring the legacy database.
