<?php

namespace Database\Seeders;

use App\Domain\Billing\Services\SaasPlanBackfillService;
use App\Domain\Identity\Services\LegacyPasswordAdapter;
use App\Domain\Identity\Services\TenantBackfillService;
use App\Domain\Settings\Services\TenantSettingsResolver;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Deterministic, PII-free, secret-free sanitized baseline fixture seeder.
 * Safe to run repeatedly (idempotent insert-if-missing / ignore).
 */
class SanitizedBaselineSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array<int, string> $referenceStatements */
        $referenceStatements = require database_path('seeders/data/legacy_reference_seed.php');
        foreach ($referenceStatements as $sql) {
            DB::unprepared($sql);
        }

        $passwords = app(LegacyPasswordAdapter::class);
        $settingsResolver = app(TenantSettingsResolver::class);

        $this->seedCompanies($settingsResolver);
        $this->seedOutlets();
        $this->seedRolesAndAccess();
        $this->seedUsers($passwords);
        $this->seedSettingsAndPlans();
        $this->seedInfrastructureAndCatalog();
        $this->seedCustomersSuppliersAndPayments();
        $this->seedBaselineTransactions();
        app(TenantBackfillService::class)->backfill();
    }

    private function seedCompanies(TenantSettingsResolver $settingsResolver): void
    {
        $encryptedPayment = $settingsResolver->encryptSecretPayload([
            'field_2' => '1',
            'field_3' => '1',
            'field_5' => '1',
            'field_2_v' => 'sandbox',
            'field_3_v' => 'sandbox',
            'field_4_v' => 'sandbox',
            'field_2_key_1' => 'paypal_sandbox_client_placeholder',
            'field_2_key_2' => 'paypal_sandbox_secret_placeholder',
            'field_3_key_1' => 'sk_test_placeholder_000000000000',
            'field_3_key_2' => 'pk_test_placeholder_000000000000',
            'field_4_key_1' => 'rzp_test_placeholder_000',
            'field_4_key_2' => 'rzp_secret_placeholder_000',
        ]);
        $encryptedSmtp = $settingsResolver->encryptSecretPayload([
            'enable_status' => '1',
            'host_name' => '127.0.0.1',
            'port_address' => '1025',
            'user_name' => 'mail-test@zolo.test',
            'password' => 'smtp-test-placeholder',
        ]);
        $encryptedSms = $settingsResolver->encryptSecretPayload([
            'field_1_0' => 'AC_TEST_PLACEHOLDER',
            'field_1_1' => 'TWILIO_TOKEN_PLACEHOLDER',
            'field_1_2' => '+919800000000',
        ]);

        $companies = [
            [
                'id' => 1,
                'business_name' => 'Zolo Bistro Co',
                'short_name' => 'ZB',
                'website' => 'https://bistro.zolo.test',
                'date_format' => 'd/m/Y',
                'zone_name' => 'Asia/Kolkata',
                'currency' => '₹',
                'currency_position' => 'Before Amount',
                'precision' => '2',
                'default_customer' => 1,
                'default_waiter' => 5,
                'default_payment' => 1,
                'payment_settings' => $encryptedPayment,
                'address' => '100 MG Road, Bengaluru',
                'phone' => '+919800000001',
                'invoice_footer' => 'Thank you for dining with Zolo Bistro!',
                'print_format_invoice' => '80mm',
                'collect_tax' => 'Yes',
                'tax_title' => 'GST',
                'tax_registration_no' => 'GST-ZOLO-001',
                'tax_is_gst' => 'Yes',
                'state_code' => 'KA-29',
                'tax_setting' => json_encode([
                    ['id' => '1', 'tax' => 'CGST', 'tax_rate' => '9'],
                    ['id' => '2', 'tax' => 'SGST', 'tax_rate' => '9'],
                    ['id' => '3', 'tax' => 'VAT', 'tax_rate' => '5'],
                ], JSON_THROW_ON_ERROR),
                'tax_string' => 'CGST:SGST:VAT:',
                'tax_type' => 1,
                'decimals_separator' => '.',
                'thousands_separator' => '',
                'is_active' => 1,
                'is_rounding_enable' => 0,
                'is_loyalty_enable' => 'Yes',
                'minimum_point_to_redeem' => 10,
                'loyalty_rate' => 0.1,
                'del_status' => 'Live',
                'smtp_details' => $encryptedSmtp,
                'sms_details' => $encryptedSms,
                'white_label' => json_encode(['site_name' => 'Zolo Bistro Co', 'footer' => 'Zolo Bistro Co'], JSON_THROW_ON_ERROR),
                'languge_manifesto' => 'sGmsJaFJVEFCrt1',
                'language_manifesto' => 'eriutoeri',
                'pre_or_post_payment' => 1,
                'sos_enable_self_order' => 'Yes',
                'sos_enable_online_order' => 'Yes',
                'sos_enable_reservation' => 'Yes',
                'service_type' => 'delivery',
                'delivery_amount' => '10%',
                'apply_on_delivery_charge' => 2,
                'kot_print_online_self_order' => 1,
                'show_order_full_short' => 1,
            ],
            [
                'id' => 2,
                'business_name' => 'Second Tenant Foods',
                'short_name' => 'ST',
                'website' => 'https://tenant2.zolo.test',
                'date_format' => 'd/m/Y',
                'zone_name' => 'Asia/Kolkata',
                'currency' => 'EUR',
                'currency_position' => 'Before Amount',
                'precision' => '2',
                'default_customer' => 2,
                'default_waiter' => null,
                'default_payment' => 4,
                'payment_settings' => $encryptedPayment,
                'address' => '200 Second Avenue',
                'phone' => '+15550202000',
                'invoice_footer' => 'Thank you for visiting Second Tenant Foods!',
                'print_format_invoice' => '80mm',
                'collect_tax' => 'Yes',
                'tax_title' => 'VAT',
                'tax_registration_no' => 'VAT-TEN2-002',
                'tax_is_gst' => 'No',
                'state_code' => '',
                'tax_setting' => json_encode([
                    ['id' => '1', 'tax' => 'VAT', 'tax_rate' => '10'],
                ], JSON_THROW_ON_ERROR),
                'tax_string' => 'VAT:',
                'tax_type' => 1,
                'decimals_separator' => '.',
                'thousands_separator' => '',
                'is_active' => 1,
                'is_rounding_enable' => 0,
                'is_loyalty_enable' => 'No',
                'minimum_point_to_redeem' => 0,
                'loyalty_rate' => 0.0,
                'del_status' => 'Live',
                'smtp_details' => $encryptedSmtp,
                'sms_details' => $encryptedSms,
                'white_label' => json_encode(['site_name' => 'Second Tenant Foods', 'footer' => 'Second Tenant Foods'], JSON_THROW_ON_ERROR),
                'languge_manifesto' => 'sGmsJaFJVEFCrt1',
                'language_manifesto' => 'eriutoeri',
                'pre_or_post_payment' => 1,
                'sos_enable_self_order' => 'Yes',
                'sos_enable_online_order' => 'Yes',
                'sos_enable_reservation' => 'Yes',
                'service_type' => 'delivery',
                'delivery_amount' => '0',
                'apply_on_delivery_charge' => 2,
                'kot_print_online_self_order' => 2,
                'show_order_full_short' => 1,
            ],
        ];

        foreach ($companies as $row) {
            DB::table('tbl_companies')->insertOrIgnore($row);
        }
    }

    private function seedOutlets(): void
    {
        $outlets = [
            ['id' => 1, 'outlet_name' => 'Main Dining', 'outlet_code' => 'ZB-01', 'address' => '100 Market Street', 'phone' => '+15550101001', 'email' => 'main@zolo.test', 'company_id' => 1, 'has_kitchen' => 'Yes', 'active_status' => 'active', 'del_status' => 'Live', 'is_zatca_enable' => 0],
            ['id' => 2, 'outlet_name' => 'Express Counter', 'outlet_code' => 'ZB-02', 'address' => '102 Market Street', 'phone' => '+15550101002', 'email' => 'express@zolo.test', 'company_id' => 1, 'has_kitchen' => 'Yes', 'active_status' => 'active', 'del_status' => 'Live', 'is_zatca_enable' => 0],
            ['id' => 3, 'outlet_name' => 'Central Kitchen', 'outlet_code' => 'ST-01', 'address' => '200 Second Avenue', 'phone' => '+15550202001', 'email' => 'central@tenant2.test', 'company_id' => 2, 'has_kitchen' => 'Yes', 'active_status' => 'active', 'del_status' => 'Live', 'is_zatca_enable' => 0],
            ['id' => 4, 'outlet_name' => 'Kiosk Branch', 'outlet_code' => 'ST-02', 'address' => '205 Second Avenue', 'phone' => '+15550202002', 'email' => 'kiosk@tenant2.test', 'company_id' => 2, 'has_kitchen' => 'No', 'active_status' => 'active', 'del_status' => 'Live', 'is_zatca_enable' => 0],
        ];
        foreach ($outlets as $row) {
            DB::table('tbl_outlets')->insertOrIgnore($row);
        }
    }

    private function seedRolesAndAccess(): void
    {
        $roles = [
            ['id' => 1, 'role_name' => 'Cashier Role', 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'role_name' => 'Waiter Role', 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 3, 'role_name' => 'Cashier Role T2', 'company_id' => 2, 'del_status' => 'Live'],
        ];
        foreach ($roles as $row) {
            DB::table('tbl_roles')->insertOrIgnore($row);
        }

        $roleAccess = [
            ['id' => 1, 'role_id' => 1, 'access_parent_id' => 73, 'access_child_id' => 74, 'del_status' => 'Live'],
            ['id' => 2, 'role_id' => 1, 'access_parent_id' => 73, 'access_child_id' => 84, 'del_status' => 'Live'],
            ['id' => 3, 'role_id' => 1, 'access_parent_id' => 73, 'access_child_id' => 94, 'del_status' => 'Live'],
            ['id' => 4, 'role_id' => 1, 'access_parent_id' => 123, 'access_child_id' => 124, 'del_status' => 'Live'],
            ['id' => 5, 'role_id' => 2, 'access_parent_id' => 73, 'access_child_id' => 74, 'del_status' => 'Live'],
            ['id' => 6, 'role_id' => 2, 'access_parent_id' => 104, 'access_child_id' => 105, 'del_status' => 'Live'],
            ['id' => 7, 'role_id' => 3, 'access_parent_id' => 73, 'access_child_id' => 74, 'del_status' => 'Live'],
            ['id' => 8, 'role_id' => 3, 'access_parent_id' => 73, 'access_child_id' => 84, 'del_status' => 'Live'],
            ['id' => 9, 'role_id' => 3, 'access_parent_id' => 123, 'access_child_id' => 124, 'del_status' => 'Live'],
        ];
        foreach ($roleAccess as $row) {
            DB::table('tbl_role_access')->insertOrIgnore($row);
        }
    }

    private function seedUsers(LegacyPasswordAdapter $passwords): void
    {
        $strongHash = $passwords->hashPassword('ZoloPass123!');
        $pin1234 = $passwords->hashPin('1234');
        $pin5678 = $passwords->hashPin('5678');

        $users = [
            [
                'id' => 1, 'full_name' => 'Platform SuperAdmin', 'phone' => '+15550000001',
                'email_address' => 'superadmin@zolo.test', 'password' => $strongHash, 'password_algo' => 'argon2id',
                'designation' => 'Super Admin', 'will_login' => 'Yes', 'role' => 'Super Admin',
                'outlet_id' => 1, 'outlets' => '1,2', 'company_id' => 1, 'language' => 'english',
                'active_status' => 'Active', 'del_status' => 'Live', 'login_pin' => null, 'login_pin_hash' => null, 'role_id' => null,
            ],
            [
                'id' => 2, 'full_name' => 'Company One Admin', 'phone' => '+15550000002',
                'email_address' => 'admin@zolo.test', 'password' => $strongHash, 'password_algo' => 'argon2id',
                'designation' => 'Admin', 'will_login' => 'Yes', 'role' => 'Admin',
                'outlet_id' => 1, 'outlets' => '1,2', 'company_id' => 1, 'language' => 'english',
                'active_status' => 'Active', 'del_status' => 'Live', 'login_pin' => null, 'login_pin_hash' => null, 'role_id' => null,
            ],
            [
                'id' => 3, 'full_name' => 'Outlet One Manager', 'phone' => '+15550000003',
                'email_address' => 'manager@zolo.test', 'password' => $strongHash, 'password_algo' => 'argon2id',
                'designation' => 'Manager', 'will_login' => 'Yes', 'role' => 'User',
                'outlet_id' => 1, 'outlets' => '1', 'company_id' => 1, 'language' => 'english',
                'active_status' => 'Active', 'del_status' => 'Live', 'login_pin' => null, 'login_pin_hash' => null, 'role_id' => 1,
            ],
            [
                'id' => 4, 'full_name' => 'Outlet One Cashier', 'phone' => '+15550000004',
                'email_address' => 'cashier@zolo.test', 'password' => $strongHash, 'password_algo' => 'argon2id',
                'designation' => 'Cashier', 'will_login' => 'Yes', 'role' => 'User',
                'outlet_id' => 1, 'outlets' => '1', 'company_id' => 1, 'language' => 'english',
                'active_status' => 'Active', 'del_status' => 'Live', 'login_pin' => null, 'login_pin_hash' => $pin1234, 'role_id' => 1,
            ],
            [
                'id' => 5, 'full_name' => 'Outlet One Waiter', 'phone' => '+15550000005',
                'email_address' => 'waiter@zolo.test', 'password' => $strongHash, 'password_algo' => 'argon2id',
                'designation' => 'Waiter', 'will_login' => 'Yes', 'role' => 'User',
                'outlet_id' => 1, 'outlets' => '1', 'company_id' => 1, 'language' => 'english',
                'active_status' => 'Active', 'del_status' => 'Live', 'login_pin' => null, 'login_pin_hash' => $pin5678, 'role_id' => 2,
            ],
            [
                'id' => 6, 'full_name' => 'Legacy MD5 User', 'phone' => '+15550000006',
                'email_address' => 'legacy.md5@zolo.test', 'password' => md5('LegacyPass1!'), 'password_algo' => 'legacy_md5',
                'designation' => 'Cashier', 'will_login' => 'Yes', 'role' => 'User',
                'outlet_id' => 1, 'outlets' => '1', 'company_id' => 1, 'language' => 'english',
                'active_status' => 'Active', 'del_status' => 'Live', 'login_pin' => '4321', 'login_pin_hash' => null, 'role_id' => 1,
            ],
            [
                'id' => 7, 'full_name' => 'Tenant Two Admin', 'phone' => '+15550000007',
                'email_address' => 'admin2@tenant2.test', 'password' => $strongHash, 'password_algo' => 'argon2id',
                'designation' => 'Admin', 'will_login' => 'Yes', 'role' => 'Admin',
                'outlet_id' => 3, 'outlets' => '3,4', 'company_id' => 2, 'language' => 'english',
                'active_status' => 'Active', 'del_status' => 'Live', 'login_pin' => null, 'login_pin_hash' => null, 'role_id' => null,
            ],
            [
                'id' => 8, 'full_name' => 'Tenant Two Cashier', 'phone' => '+15550000008',
                'email_address' => 'cashier2@tenant2.test', 'password' => $strongHash, 'password_algo' => 'argon2id',
                'designation' => 'Cashier', 'will_login' => 'Yes', 'role' => 'User',
                'outlet_id' => 3, 'outlets' => '3', 'company_id' => 2, 'language' => 'english',
                'active_status' => 'Active', 'del_status' => 'Live', 'login_pin' => null, 'login_pin_hash' => null, 'role_id' => 3,
            ],
        ];
        foreach ($users as $row) {
            DB::table('tbl_users')->insertOrIgnore($row);
        }
    }

    private function seedSettingsAndPlans(): void
    {
        DB::table('tbl_settings')->insertOrIgnore([
            ['id' => 1, 'site_name' => 'Zolo Bistro Co', 'footer' => 'Zolo POS Pro', 'system_logo' => 'logo.png', 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'site_name' => 'Second Tenant Foods', 'footer' => 'Second Tenant POS', 'system_logo' => 'logo2.png', 'company_id' => 2, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_plugins')->insertOrIgnore([
            'id' => 1, 'name' => 'SaaS', 'product_id' => 1, 'details' => 'Multi-tenant SaaS module',
            'bestoro' => 'fTzfWnSWR', 'active_status' => 'Active', 'installation_date' => '2026-01-01',
            'version' => '7.8', 'company_id' => 1, 'del_status' => 'Live',
        ]);

        DB::table('tbl_pricing_plans')->insertOrIgnore([
            ['id' => 1, 'plan_name' => 'Starter Monthly', 'payment_type' => '1', 'monthly_cost' => 19.99, 'price_for_month2' => 199.99, 'number_of_maximum_users' => '10', 'number_of_maximum_outlets' => '2', 'number_of_maximum_invoices' => '5000', 'trail_days' => '14', 'free_trial_status' => 'Yes', 'is_recommended' => 'No', 'description' => 'Starter plan', 'price_interval' => 'monthly', 'del_status' => 'Live'],
            ['id' => 2, 'plan_name' => 'Pro Monthly', 'payment_type' => '1', 'monthly_cost' => 49.99, 'price_for_month2' => 499.99, 'number_of_maximum_users' => '50', 'number_of_maximum_outlets' => '10', 'number_of_maximum_invoices' => '50000', 'trail_days' => '14', 'free_trial_status' => 'No', 'is_recommended' => 'Yes', 'description' => 'Pro restaurant plan', 'price_interval' => 'monthly', 'del_status' => 'Live'],
        ]);
    }

    private function seedInfrastructureAndCatalog(): void
    {
        DB::table('tbl_printers')->insertOrIgnore([
            ['id' => 1, 'title' => 'Main Counter 80mm', 'type' => 'network', 'profile_' => 'default', 'characters_per_line' => 48, 'printer_ip_address' => '127.0.0.1', 'printer_port' => '9100', 'company_id' => 1, 'outlet_id' => 1, 'printing_choice' => 'web_browser', 'print_format' => '80mm', 'del_status' => 'Live'],
            ['id' => 2, 'title' => 'Main Kitchen KOT', 'type' => 'network', 'profile_' => 'default', 'characters_per_line' => 42, 'printer_ip_address' => '127.0.0.1', 'printer_port' => '9101', 'company_id' => 1, 'outlet_id' => 1, 'printing_choice' => 'direct_print', 'print_format' => '80mm', 'del_status' => 'Live'],
        ]);

        DB::table('tbl_counters')->insertOrIgnore([
            ['id' => 1, 'name' => 'Counter A', 'outlet_id' => '1', 'invoice_printer_id' => 1, 'bill_printer_id' => 1, 'description' => 'Main Counter', 'added_date' => '2026-01-01', 'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'name' => 'Counter B', 'outlet_id' => '1', 'invoice_printer_id' => 1, 'bill_printer_id' => 1, 'description' => 'Secondary Counter', 'added_date' => '2026-01-01', 'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 3, 'name' => 'Tenant2 Counter', 'outlet_id' => '3', 'invoice_printer_id' => 0, 'bill_printer_id' => 0, 'description' => 'T2 Main', 'added_date' => '2026-01-01', 'user_id' => 7, 'company_id' => 2, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_areas')->insertOrIgnore([
            ['id' => 1, 'outlet_id' => 1, 'area_name' => 'Main Hall', 'description' => 'Indoor seating', 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'outlet_id' => 3, 'area_name' => 'T2 Hall', 'description' => 'Tenant 2 hall', 'company_id' => 2, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_tables')->insertOrIgnore([
            ['id' => 1, 'area' => 1, 'name' => 'T1', 'sit_capacity' => '4', 'position' => '1', 'outlet_id' => 1, 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'area' => 1, 'name' => 'T2', 'sit_capacity' => '4', 'position' => '2', 'outlet_id' => 1, 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 3, 'area' => 2, 'name' => 'T2-A1', 'sit_capacity' => '2', 'position' => '1', 'outlet_id' => 3, 'company_id' => 2, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_kitchens')->insertOrIgnore([
            ['id' => 1, 'name' => 'Hot Kitchen', 'printer_id' => 2, 'company_id' => 1, 'outlet_id' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'name' => 'Bar Station', 'printer_id' => 2, 'company_id' => 1, 'outlet_id' => 1, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_units')->insertOrIgnore([
            ['id' => 1, 'unit_name' => 'kg', 'description' => 'Kilogram', 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'unit_name' => 'g', 'description' => 'Gram', 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 3, 'unit_name' => 'pcs', 'description' => 'Pieces', 'company_id' => 1, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_ingredient_categories')->insertOrIgnore([
            ['id' => 1, 'category_name' => 'Proteins & Produce', 'description' => 'Core ingredients', 'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_ingredients')->insertOrIgnore([
            ['id' => 1, 'code' => 'ING-001', 'name' => 'Burger Patty', 'category_id' => 1, 'purchase_price' => 2.50, 'alert_quantity' => 10, 'unit_id' => 3, 'purchase_unit_id' => 3, 'conversion_rate' => 1, 'consumption_unit_cost' => 2.50, 'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'code' => 'ING-002', 'name' => 'Burger Bun', 'category_id' => 1, 'purchase_price' => 0.50, 'alert_quantity' => 20, 'unit_id' => 3, 'purchase_unit_id' => 3, 'conversion_rate' => 1, 'consumption_unit_cost' => 0.50, 'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 3, 'code' => 'ING-003', 'name' => 'Cheese Slice', 'category_id' => 1, 'purchase_price' => 0.30, 'alert_quantity' => 20, 'unit_id' => 3, 'purchase_unit_id' => 3, 'conversion_rate' => 1, 'consumption_unit_cost' => 0.30, 'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_food_menu_categories')->insertOrIgnore([
            ['id' => 1, 'category_name' => 'Burgers', 'description' => 'Signature burgers', 'user_id' => 2, 'company_id' => 1, 'order_by' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'category_name' => 'Beverages', 'description' => 'Cold drinks', 'user_id' => 2, 'company_id' => 1, 'order_by' => 2, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_kitchen_categories')->insertOrIgnore([
            ['id' => 1, 'kitchen_id' => 1, 'cat_id' => 1, 'via_printer' => 2, 'outlet_id' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'kitchen_id' => 2, 'cat_id' => 2, 'via_printer' => 2, 'outlet_id' => 1, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_food_menus')->insertOrIgnore([
            [
                'id' => 1, 'code' => 'MENU-001', 'name' => 'Classic Burger', 'category_id' => 1,
                'sale_price' => 10.00, 'sale_price_take_away' => 10.00, 'sale_price_delivery' => 11.00,
                'tax_information' => json_encode([
                    ['tax_field_id' => 1, 'tax_field_company_id' => 1, 'tax_field_name' => 'CGST', 'tax_field_percentage' => '9'],
                    ['tax_field_id' => 2, 'tax_field_company_id' => 1, 'tax_field_name' => 'SGST', 'tax_field_percentage' => '9'],
                ], JSON_THROW_ON_ERROR),
                'tax_string' => 'CGST:SGST:', 'total_cost' => 3.00, 'loyalty_point' => 2,
                'product_type' => 1, 'combo_ids' => null, 'veg_item' => 'Veg No', 'beverage_item' => 'Bev No', 'bar_item' => 'Bar No',
                'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live', 'show_online' => 'Yes',
            ],
            [
                'id' => 2, 'code' => 'MENU-002', 'name' => 'Iced Cola', 'category_id' => 2,
                'sale_price' => 3.00, 'sale_price_take_away' => 3.00, 'sale_price_delivery' => 3.50,
                'tax_information' => json_encode([
                    ['tax_field_id' => 3, 'tax_field_company_id' => 1, 'tax_field_name' => 'VAT', 'tax_field_percentage' => '5'],
                ], JSON_THROW_ON_ERROR),
                'tax_string' => 'VAT:', 'total_cost' => 0.80, 'loyalty_point' => 1,
                'product_type' => 1, 'combo_ids' => null, 'veg_item' => 'Veg Yes', 'beverage_item' => 'Bev Yes', 'bar_item' => 'Bar Yes',
                'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live', 'show_online' => 'Yes',
            ],
            [
                'id' => 3, 'code' => 'MENU-003', 'name' => 'Burger Combo', 'category_id' => 1,
                'sale_price' => 12.00, 'sale_price_take_away' => 12.00, 'sale_price_delivery' => 13.00,
                'tax_information' => json_encode([
                    ['tax_field_id' => 1, 'tax_field_company_id' => 1, 'tax_field_name' => 'CGST', 'tax_field_percentage' => '9'],
                    ['tax_field_id' => 2, 'tax_field_company_id' => 1, 'tax_field_name' => 'SGST', 'tax_field_percentage' => '9'],
                ], JSON_THROW_ON_ERROR),
                'tax_string' => 'CGST:SGST:', 'total_cost' => 3.80, 'loyalty_point' => 3,
                'product_type' => 2, 'combo_ids' => '1,2', 'veg_item' => 'Veg No', 'beverage_item' => 'Bev No', 'bar_item' => 'Bar No',
                'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live', 'show_online' => 'Yes',
            ],
        ]);

        DB::table('tbl_food_menus_ingredients')->insertOrIgnore([
            ['id' => 1, 'ingredient_id' => 1, 'consumption' => 1.00, 'food_menu_id' => 1, 'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live', 'cost' => 2.50, 'total' => 2.50],
            ['id' => 2, 'ingredient_id' => 2, 'consumption' => 1.00, 'food_menu_id' => 1, 'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live', 'cost' => 0.50, 'total' => 0.50],
        ]);

        DB::table('tbl_combo_food_menus')->insertOrIgnore([
            ['id' => 1, 'name' => 'Classic Burger', 'quantity' => 1, 'food_menu_id' => 3, 'added_food_menu_id' => 1, 'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'name' => 'Iced Cola', 'quantity' => 1, 'food_menu_id' => 3, 'added_food_menu_id' => 2, 'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_modifiers')->insertOrIgnore([
            ['id' => 1, 'name' => 'Extra Cheese', 'price' => 1.50, 'description' => 'Double cheese', 'user_id' => 2, 'company_id' => 1, 'total_cost' => 0.30, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_modifier_ingredients')->insertOrIgnore([
            ['id' => 1, 'ingredient_id' => 3, 'consumption' => 1.0, 'modifier_id' => 1, 'user_id' => 2, 'company_id' => 1, 'cost' => 0.30, 'total' => 0.30, 'del_status' => 'Live'],
        ]);
    }

    private function seedCustomersSuppliersAndPayments(): void
    {
        DB::table('tbl_customers')->insertOrIgnore([
            ['id' => 1, 'name' => 'Walk-in Customer', 'phone' => '0000000000', 'email' => 'walkin@zolo.test', 'address' => '', 'company_id' => 1, 'user_id' => 2, 'del_status' => 'Live', 'default_discount' => '0'],
            ['id' => 2, 'name' => 'Walk-in T2', 'phone' => '0000000001', 'email' => 'walkin@tenant2.test', 'address' => '', 'company_id' => 2, 'user_id' => 7, 'del_status' => 'Live', 'default_discount' => '0'],
        ]);

        DB::table('tbl_suppliers')->insertOrIgnore([
            ['id' => 1, 'name' => 'Fresh Foods Supply', 'contact_person' => 'Alex Buyer', 'phone' => '+15550300001', 'email' => 'supplier@zolo.test', 'address' => '10 Depot Way', 'user_id' => 2, 'company_id' => 1, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_payment_methods')->insertOrIgnore([
            ['id' => 1, 'name' => 'Cash', 'description' => 'Cash Drawer', 'user_id' => 2, 'company_id' => 1, 'order_by' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'name' => 'Card', 'description' => 'Card Terminal', 'user_id' => 2, 'company_id' => 1, 'order_by' => 2, 'del_status' => 'Live'],
            ['id' => 3, 'name' => 'Loyalty Point', 'description' => 'Loyalty Redemption', 'user_id' => 2, 'company_id' => 1, 'order_by' => 3, 'del_status' => 'Live'],
            ['id' => 4, 'name' => 'Cash T2', 'description' => 'Tenant 2 Cash', 'user_id' => 7, 'company_id' => 2, 'order_by' => 1, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_denominations')->insertOrIgnore([
            ['id' => 1, 'amount' => 100, 'description' => '100 Bill', 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'amount' => 20, 'description' => '20 Bill', 'company_id' => 1, 'del_status' => 'Live'],
            ['id' => 3, 'amount' => 5, 'description' => '5 Bill', 'company_id' => 1, 'del_status' => 'Live'],
        ]);
    }

    private function seedBaselineTransactions(): void
    {
        DB::table('tbl_purchase')->insertOrIgnore([
            ['id' => 1, 'reference_no' => 'PUR-000001', 'supplier_id' => 1, 'date' => '2026-12-01', 'subtotal' => 330.00, 'grand_total' => 330.00, 'paid' => 330.00, 'due' => 0.00, 'user_id' => 2, 'outlet_id' => 1, 'del_status' => 'Live'],
        ]);
        DB::table('tbl_purchase_ingredients')->insertOrIgnore([
            ['id' => 1, 'ingredient_id' => 1, 'unit_price' => 2.50, 'quantity_amount' => 100.00, 'total' => 250.00, 'purchase_id' => 1, 'outlet_id' => 1, 'del_status' => 'Live'],
            ['id' => 2, 'ingredient_id' => 2, 'unit_price' => 0.50, 'quantity_amount' => 100.00, 'total' => 50.00, 'purchase_id' => 1, 'outlet_id' => 1, 'del_status' => 'Live'],
            ['id' => 3, 'ingredient_id' => 3, 'unit_price' => 0.30, 'quantity_amount' => 100.00, 'total' => 30.00, 'purchase_id' => 1, 'outlet_id' => 1, 'del_status' => 'Live'],
        ]);

        DB::table('tbl_register')->insertOrIgnore([
            'id' => 1, 'opening_balance' => 200.00, 'closing_balance' => 0.00,
            'opening_balance_date_time' => '2026-12-01 08:00:00',
            'sale_paid_amount' => 11.80, 'refund_amount' => 0.00, 'customer_due_receive' => 0.00,
            'register_status' => 1, 'total_purchase' => 0.00, 'total_due_payment' => 0.00, 'total_expense' => 0.00,
            'user_id' => 4, 'outlet_id' => 1, 'company_id' => 1, 'counter_id' => 1,
        ]);

        DB::table('tbl_sales')->insertOrIgnore([
            'id' => 1, 'customer_id' => '1', 'sale_no' => '000001', 'total_items' => 1,
            'sub_total' => 10.00, 'paid_amount' => 11.80, 'due_amount' => 0.00,
            'disc' => '0', 'disc_actual' => 0.00, 'vat' => 1.80, 'total_payable' => 11.80,
            'payment_method_id' => 1, 'close_time' => '09:15:00', 'table_id' => 1,
            'total_item_discount_amount' => 0.00, 'sub_total_with_discount' => 10.00,
            'sub_total_discount_amount' => 0.00, 'total_discount_amount' => 0.00,
            'sub_total_discount_value' => '0', 'sub_total_discount_type' => 'fixed',
            'sale_date' => '2026-12-01', 'order_time' => '09:05:00',
            'user_id' => 4, 'waiter_id' => 5, 'outlet_id' => 1, 'company_id' => 1,
            'order_status' => 3, 'order_type' => 1, 'del_status' => 'Live', 'counter_id' => 1,
            'given_amount' => 20.00, 'change_amount' => 8.20,
            'sale_vat_objects' => json_encode([['tax_field_id' => 1, 'tax_field_type' => 'CGST', 'tax_field_amount' => '0.90'], ['tax_field_id' => 2, 'tax_field_type' => 'SGST', 'tax_field_amount' => '0.90']], JSON_THROW_ON_ERROR),
        ]);
        DB::table('tbl_sales_details')->insertOrIgnore([
            'id' => 1, 'food_menu_id' => 1, 'menu_name' => 'Classic Burger', 'qty' => 1, 'tmp_qty' => 1,
            'menu_price_without_discount' => 10.00, 'menu_price_with_discount' => 10.00,
            'menu_unit_price' => 10.00, 'menu_vat_percentage' => 18.00,
            'discount_type' => 'plain', 'previous_id' => 0, 'sales_id' => 1,
            'order_status' => 3, 'user_id' => 4, 'outlet_id' => 1, 'del_status' => 'Live',
        ]);
        DB::table('tbl_sale_payments')->insertOrIgnore([
            'id' => 1, 'payment_id' => 1, 'amount' => 11.80, 'sale_id' => 1,
            'del_status' => 'Live', 'counter_id' => 1, 'user_id' => 4, 'outlet_id' => 1, 'payment_name' => 'Cash',
        ]);
        DB::table('tbl_sale_consumptions')->insertOrIgnore([
            'id' => 1, 'sale_id' => 1, 'order_status' => 3, 'user_id' => 4, 'outlet_id' => 1, 'del_status' => 'Live',
        ]);
        DB::table('tbl_sale_consumptions_of_menus')->insertOrIgnore([
            ['id' => 1, 'ingredient_id' => 1, 'consumption' => 1.00, 'sale_consumption_id' => 1, 'sales_id' => 1, 'order_status' => 3, 'food_menu_id' => 1, 'user_id' => 4, 'outlet_id' => 1, 'del_status' => 'Live', 'cost' => 2.50, 'status' => 1],
            ['id' => 2, 'ingredient_id' => 2, 'consumption' => 1.00, 'sale_consumption_id' => 1, 'sales_id' => 1, 'order_status' => 3, 'food_menu_id' => 1, 'user_id' => 4, 'outlet_id' => 1, 'del_status' => 'Live', 'cost' => 0.50, 'status' => 1],
        ]);

        app(SaasPlanBackfillService::class)->syncPlansAndSubscriptions();
    }
}
