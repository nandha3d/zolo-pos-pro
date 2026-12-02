# Parity recovery implementation evidence

## Candidate

`fix/legacy-feature-parity` starts from `foundation/saas` at `7b8882ba06eb389849faa26e0f4d5535ea4be165` and fast-forwards through the UI baseline at `c1291c86f1f7859aec38f672f23e0164282eb209`. The latest upstream UI recovery was integrated from `origin/fix/legacy-feature-parity` at `6a574a28`. The legacy source reference is `9c6a2ca760c157da733934e728680f2dd0aa3978`. The implementation is in the working tree. CI and release evidence for a committed candidate are open.

## Backend and browser workflows

- Suppliers have company-scoped list, detail, create, edit, and archive routes. Archive preserves purchase linkage and checks recorded balances at every outlet in the company. Supplier ledger reconciliation against the original workflow remains open.
- Purchases have outlet-scoped list, detail, and create routes. Web and API writes share validation and stock posting. The transaction locks the outlet and supplier, calculates line and header totals with BCMath, writes an audit entry, and stores the replay receipt alongside the purchase. The additive migration leaves existing records and their legacy numeric columns in place. Purchase reversal, barcode and print workflows, and legacy tax and discount reconciliation remain open.
- The report registry exposes the 36 existing report keys through permission-filtered pages. Report views require the corresponding legacy grant. Exports also require `export_reporting`. Company-wide attendance and loyalty reports require the company-wide grant. Exact legacy filters, timezone behavior, and ledger totals remain open for review.
- POS checkout uses the live catalog and distinguishes a confirmed online sale from a locally queued offline operation. Offline replay matches the server contract and removes a pending operation only after acknowledgment. The server commits the operation and replay receipt together. Physical device pairing, lease enforcement across all POS workflows, and hardware verification remain open.
- The upstream UI supplies the grouped sidebar, Dashboard updates, responsive POS layouts, and Customer and Expense pages. Its `NavigationRegistry` drives both desktop and mobile links. Procurement and report links use the same permissions as their pages.

## Inventory and gate

[The feature manifest](feature-manifest.csv) contains 635 controller inventory entries, 171 literal menu targets, and 48 effective route aliases. Some entries describe alternate links into the same workflow. The manifest records 91 partial mappings and 763 entries pending mapping or disposition. Inventory for dynamically generated navigation, AJAX actions, keyboard shortcuts, and conditional settings still requires review.

`php artisan zolo:parity:check --allow-open` validates the working manifest against Laravel routes, views, named handlers, and documented OpenAPI operations. CI runs it before and after route caching and archives the actual route list. The strict command fails on open entries and uses same-run JUnit results to validate test IDs for completed rows. Historical CSV results predate this candidate. Approval fields remain open.

## CI and security

- The Linux and Windows frontend jobs run Vitest against `tests/Unit`. The Linux build shares its Vite manifest and assets with both PHP jobs and the authenticated browser job. A mandatory aggregate check rejects failed or skipped prerequisites.
- Composer installs on the same PHP base as the application image. Docker image inputs are pinned to registry digests. Linux CI builds both images, boots them against disposable MySQL, then scans each image and produces a dependency SBOM. Local Docker and WSL execution are unavailable.
- Trivy reported old dependencies in `main_script/application/libraries/paypal-php-sdk/paypal/rest-api-sdk-php/Gemfile.lock`, `main_script/application/libraries/razorpay/razorpay-php/composer.lock`, the Bootstrap, Bootstrap Datepicker, and Raphael lockfiles under `main_script/assets/bower_components/`, and the Bootstrap lockfile under `main_script/print_server/assets/bower_components/`. The filesystem scan still includes these source trees. The Docker build context and Laravel public web root exclude them. Finding disposition and a restricted legacy reference location remain open.
- Credential-shaped values were cleared from `main_script/application/config/stripe.php` and `main_script/install/db.json`. Repository visibility is public and earlier commits contain the matches. Stripe account provenance, revocation or rotation, and history disposition require the account owner. The prior Actions run still records the original security failure. [GitHub Actions run 46835957351](https://github.com/nandha3d/zolo-pos-pro/actions/runs/46835957351)

## Local validation on 2 December 2026

- PHP 8.5.12 and MySQL 8.4.4 ran on an isolated local fixture. The cached route snapshot contains 246 entries at `storage/logs/parity-routes.json`. The working manifest passes with `--allow-open`. The strict gate rejects the 854 open inventory entries.
- PHPUnit passed 62 tests and 928 assertions with zero skips after upstream integration. The suite includes the 36 report API keys, procurement scope and replay checks, grouped navigation, schema adoption, and reconciliation. JUnit is at `storage/logs/junit-parity-local.xml`.
- Playwright passed 14 tests with zero skips. The online and offline POS cases verified sale, payment, and stock consumption rows in MySQL. The offline case verified replay returned the original sale. Desktop procurement completed the supplier, purchase, and report workflow. Tests at 390 and 768 pixels verified procurement navigation and report rendering. JUnit and screenshots are under `test-results/`.
- Vitest passed 17 tests across seven suites. Vite build, TypeScript, UI governance checks, print bridge build, workflow lint, Pint, PHPStan, Composer validation and platform checks, and Composer and npm audits passed locally.
- MySQL backup and restore against disposable storage reconciled 89 legacy tables. The purchase migration rollback and reapply on the restored fixture also reconciled 89 tables. Application rollback must retain the additive schema to preserve purchase replay receipts.

## Release blockers

Full catalog, inventory, finance, outlet, staff, promotion, settings, public ordering, and remaining POS and KDS workflow recovery are open. Linux CI on the candidate, applicable vulnerability disposition, actual receipt and KOT printer and cash drawer tests, a staged backup and rollback drill, and owner release approval are open.
