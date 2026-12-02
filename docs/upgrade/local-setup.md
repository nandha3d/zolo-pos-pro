# Zolo POS Pro — Local Developer Setup (Laravel 13 Backend)

1. Local Windows runtime without Docker (EnvKit):
   ```powershell
   envkit install php 8.5.13
   envkit activate php 8.5.13
   envkit start mysql
   ```
   Use `envkit php` and `envkit composer` when running CLI commands so PHP `8.5.13` and `C:\ProgramData\envkit\conf\php\php.ini` extensions are selected cleanly.
2. Copy `.env.example` to `.env` and configure isolated local MySQL 8.4 databases (`zolo_pos_laravel_dev` and `zolo_pos_laravel_test`). Never point local `.env` at production hosts.
2. Generate application key:
   ```bash
   php artisan key:generate
   ```
3. Install PHP dependencies strictly from lockfile:
   ```bash
   composer install --no-interaction
   composer check-platform-reqs
   composer audit
   ```
4. Run migrations & sanitized baseline seeder:
   ```bash
   php artisan migrate
   php artisan db:seed --class=SanitizedBaselineSeeder
   ```
5. Verify tests & static analysis:
   ```bash
   vendor/bin/pint --test
   vendor/bin/phpstan analyse
   php artisan test
   ```
6. Legacy reference directories (`main_script/`, `updated_file/`, `documentation/`) remain read-only outside `public/` and must never be publicly served.
