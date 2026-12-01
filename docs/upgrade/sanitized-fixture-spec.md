# Zolo POS Pro — Sanitized Baseline Fixture Specification

Defines the deterministic, PII-free, secret-free baseline dataset seeded by `Database\Seeders\SanitizedBaselineSeeder` and used across Developer 1 and Developer 2 test suites:

- **Companies (2):** `Zolo Bistro Co` (`id=1`, currency `$`, precision `2`, GST `CGST 9% + SGST 9%` + `VAT 5%`, loyalty enabled) and `Second Tenant Foods` (`id=2`, currency `EUR`, precision `2`, isolated tenant).
- **Outlets (4):** 2 outlets under Company 1 (`Main Dining`, `Express Counter`) and 2 outlets under Company 2 (`Central Kitchen`, `Kiosk`).
- **Users & Roles:** Super Admin (`id=1`), Company 1 Admin, Outlet Manager, Cashier, Waiter (with Argon2id password + hashed PIN), Chef (KDS), plus Company 2 Admin & Cashier for strict cross-tenant isolation tests. Also includes 1 synthetic legacy MD5 user (`legacy.md5@zolo.test`) for migration rehash verification.
- **Catalog & Recipes:** Categories, Food Menus (regular, variant, combo, pre-made), Modifiers, Units (`kg`/`g`, `l`/`ml`, `pcs`), Ingredients with opening stock, and exact `tbl_food_menus_ingredients` / `tbl_modifier_ingredients` / `tbl_combo_food_menus` recipes.
- **Operations & Financials:** Open registers, counters, areas, tables, printers, completed sales, running kitchen orders, held orders, refunded sales, promotions, customer/supplier due balances, purchases, transfers, waste, attendance, SaaS pricing plans, and 2 offline backlog records.
- **Sanitization Guarantee:** Zero real emails, phone numbers, SMTP passwords, or payment API keys; all test credentials use `.test` domains and synthetic placeholders.
