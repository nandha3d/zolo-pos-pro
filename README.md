# Zolo POS Pro (Laravel 13 SaaS Foundation)

Standalone multi-tenant Restaurant & Retail Point of Sale (POS) platform built on Laravel 13, PHP 8.5+, MySQL 8.4 LTS, and Vite + TypeScript + Bootstrap 5.

## Security & Document Root
- **Web Document Root:** Serve `public/` exclusively. Never point a web server at the repository root or `main_script/`.
- **Legacy Reference Directories:** `main_script/`, `updated_file/`, and `documentation/` are retained offline for migration audit and reconciliation only. Do not expose them to HTTP traffic or run the legacy web installer/updater.

## Local Setup (EnvKit / Docker)
1. Install locked dependencies:
   ```sh
   composer install --no-interaction
   npm ci
   npm run build
   ```
2. Configure `.env` from `.env.example` pointing at isolated MySQL 8.4 databases (`zolo_pos_laravel_dev` and `zolo_pos_laravel_test`) with strict SQL mode (`ONLY_FULL_GROUP_BY`, `STRICT_TRANS_TABLES`).
3. Generate application key & run one-time CLI installer:
   ```sh
   php artisan key:generate
   php artisan zolo:install --seed
   ```
4. For existing v7.8 database adoption:
   ```sh
   php artisan zolo:schema:preflight
   php artisan zolo:schema:adopt-legacy
   php artisan zolo:reconcile --source=mysql --target=mysql
   ```
5. Bootstrap initial platform owner (separate platform control plane):
   ```sh
   php artisan platform:bootstrap-owner
   ```

## Verification Gates
- `vendor/bin/pint --test`
- `vendor/bin/phpstan analyse --no-progress`
- `php artisan test`
- `npm run typecheck && npm test && npm run build`
- `npx playwright test`
