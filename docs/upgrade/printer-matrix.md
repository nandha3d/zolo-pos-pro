# B01 — Printing & Thermal Device Matrix

Audited from `main_script/print_server/`, `main_script/application/libraries/Escpos.php`, `main_script/application/controllers/Printer.php`, and `main_script/frequent_changing/js/pos_script_v7.3.js`.

## 1. Current Printing Components

| Component | Path | Mechanism | Notes / Risk |
| :--- | :--- | :--- | :--- |
| **Local Print Server** | `main_script/print_server/irestora_printer_server.php` | Receives `POST` (`content_data`, `print_type`) from `pos_script_v7.3.js:1283`, uses `escpos-php/autoload.php` | Requires local PHP/XAMPP on each Windows/Linux counter PC; unauthenticated HTTP listener |
| **Print Entry / UI** | `main_script/print_server/{index.php,print.php}` | Bundles jQuery 2.0.3 + legacy print helpers | Replace with `tools/print-bridge/` desktop app |
| **Arabic Shaping** | `main_script/print_server/I18N/` | PHP Arabic glyph reshaping | Fails on thermal printers lacking Arabic codepage; B06 moves to 1-bit raster bitmap (`GS v 0`) |
| **Server ESC/POS Lib** | `main_script/application/libraries/Escpos.php` | CodeIgniter wrapper around `escpos-php` | Migrate to A-owned print job payload + B-owned bridge |
| **Printer & Counter Config** | `main_script/application/controllers/Printer.php`, `Counter.php`, `Register.php` | Per-counter `invoice_printer_id` & `bill_printer_id` | Preserve per-counter routing in Laravel 13 |

## 2. Supported Paper Widths & Templates (To Verify on Hardware in B06)

- **Thermal:** `56mm` / `58mm`, `80mm` (Invoice, Bill, KOT, Bar KOT)
- **Standard:** `A4` / Browser Print / PDF
- **Required B06 Enhancements:**
  1. Standalone Desktop Print Bridge (`tools/print-bridge/`) — no XAMPP/PHP required on counter PCs.
  2. 1-bit raster Arabic font rendering (`GS v 0`) for universal thermal printer support.
  3. Secondary language (`invoice_secondary_language`) support on all invoice templates.
  4. Always render `token_no` on invoices when present.
