# Zolo POS Pro — Legacy Dependency & SBOM Inventory

## 1. Bundled Composer Packages (26 packages)

| Location | Package | Version | License | Laravel 13 Disposition |
|---|---|---|---|---|
| `main_script/vendor` | `nikic/php-parser` | `v5.7.0` | BSD-3-Clause | Consolidate into root Composer lock or remove if transitive-only |
| `main_script/vendor` | `phpstan/phpdoc-parser` | `2.3.1` | MIT | Consolidate into root Composer lock or remove if transitive-only |
| `main_script/vendor` | `psr/log` | `3.0.2` | MIT | Consolidate into root Composer lock or remove if transitive-only |
| `main_script/vendor` | `symfony/deprecation-contracts` | `v3.6.0` | MIT | Consolidate into root Composer lock or remove if transitive-only |
| `main_script/vendor` | `symfony/finder` | `v7.4.3` | MIT | Consolidate into root Composer lock or remove if transitive-only |
| `main_script/vendor` | `symfony/polyfill-ctype` | `v1.33.0` | MIT | Consolidate into root Composer lock or remove if transitive-only |
| `main_script/vendor` | `symfony/yaml` | `v7.4.1` | MIT | Consolidate into root Composer lock or remove if transitive-only |
| `main_script/vendor` | `zircote/swagger-php` | `5.7.8` | Apache-2.0 | Maintain OpenAPI 3.1 contract under docs/upgrade/contracts/openapi.yaml |
| `application/libraries/vendor` | `firebase/php-jwt` | `v5.2.0` | BSD-3-Clause | Remove obsolete v5.2.0; use Laravel Sanctum / session auth |
| `application/libraries/vendor` | `google/apiclient` | `v2.7.0` | Apache-2.0 | Remove obsolete v2.7.0; replace with Laravel Socialite or OAuth2 Http adapter |
| `application/libraries/vendor` | `google/apiclient-services` | `v0.145` | Apache-2.0 | Remove obsolete v2.7.0; replace with Laravel Socialite or OAuth2 Http adapter |
| `application/libraries/vendor` | `google/auth` | `v1.11.1` | Apache-2.0 | Remove obsolete v2.7.0; replace with Laravel Socialite or OAuth2 Http adapter |
| `application/libraries/vendor` | `guzzlehttp/guzzle` | `7.0.1` | MIT | Replaced by Laravel 13 root Guzzle 7.9+ |
| `application/libraries/vendor` | `guzzlehttp/promises` | `v1.3.1` | MIT | Replaced by Laravel 13 root Guzzle 7.9+ |
| `application/libraries/vendor` | `guzzlehttp/psr7` | `1.6.1` | MIT | Replaced by Laravel 13 root Guzzle 7.9+ |
| `application/libraries/vendor` | `monolog/monolog` | `2.1.1` | MIT | Replaced by Laravel 13 root Monolog 3.x |
| `application/libraries/vendor` | `phpseclib/phpseclib` | `2.0.28` | MIT | Remove obsolete v2.0.28; use native OpenSSL / Sodium / Laravel Crypt |
| `application/libraries/vendor` | `psr/cache` | `1.0.1` | MIT | Consolidate into root Composer lock or remove if transitive-only |
| `application/libraries/vendor` | `psr/http-client` | `1.0.1` | MIT | Consolidate into root Composer lock or remove if transitive-only |
| `application/libraries/vendor` | `psr/http-message` | `1.0.1` | MIT | Consolidate into root Composer lock or remove if transitive-only |
| `application/libraries/vendor` | `psr/log` | `1.1.3` | MIT | Consolidate into root Composer lock or remove if transitive-only |
| `application/libraries/vendor` | `ralouphie/getallheaders` | `3.0.3` | MIT | Consolidate into root Composer lock or remove if transitive-only |
| `application/libraries/paypal-php-sdk/vendor` | `paypal/paypal-checkout-sdk` | `1.0.2` | https://github.com/paypal/Checkout-PHP-SDK/blob/master/LICENSE | Remove abandoned SDK; replace with PayPal Orders v2 REST adapter |
| `application/libraries/paypal-php-sdk/vendor` | `paypal/paypalhttp` | `1.0.1` | MIT | Remove abandoned SDK; replace with PayPal Orders v2 REST adapter |
| `application/libraries/paypal-php-sdk/vendor` | `paypal/rest-api-sdk-php` | `1.14.0` | Apache-2.0 | Remove abandoned SDK; replace with PayPal Orders v2 REST adapter |
| `application/libraries/paypal-php-sdk/vendor` | `psr/log` | `1.1.4` | MIT | Consolidate into root Composer lock or remove if transitive-only |

## 2. Manually Bundled Libraries

| Location | Library | Version | License | Laravel 13 Target |
|---|---|---|---|---|
| `application/libraries/escpos-php` | mike42/escpos-php (bundled) | legacy bundled | MIT | Retained/isolated in print-bridge or maintained adapter (Workstream B) |
| `application/libraries/razorpay` | razorpay/razorpay (bundled) | legacy bundled | MIT | Laravel Http client Razorpay REST v1 + HMAC-SHA256 adapter |
| `application/libraries/phpqrcode` | phpqrcode (bundled) | 1.1.4 era | LGPL-3.0 | chillerlan/php-qrcode (MIT) |
| `main_script/Twilio` | twilio/sdk (bundled) | legacy bundled | MIT | Laravel Http client Twilio REST adapter / queued notification |
| `application/libraries/Stripe_lib.php` | stripe/stripe-php wrapper | legacy wrapper | Proprietary/MIT | Official stripe/stripe-php current stable |
| `application/libraries/Phpmailer_lib.php` | PHPMailer wrapper | legacy wrapper | LGPL-2.1 | Laravel Mail (Symfony Mailer) |
| `application/libraries/Excel.php` | PHPExcel / legacy Excel wrapper | abandoned PHPExcel | LGPL | phpoffice/phpspreadsheet (MIT) |
| `application/libraries/Zatca_invoice.php` | First-party ZATCA Phase 1/2 helper | v7.8 | Commercial | App\Infrastructure\Legacy\ZatcaAdapter |
