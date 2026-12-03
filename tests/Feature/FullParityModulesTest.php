<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class FullParityModulesTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    public function test_catalog_and_promotions_web_workflows(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin);

        foreach ([
            '/catalog' => 'Food Menus',
            '/catalog/categories' => 'Menu Categories',
            '/catalog/ingredients' => 'Ingredients',
            '/catalog/units' => 'Units',
            '/catalog/modifiers' => 'Modifiers',
            '/catalog/pre-made-foods' => 'Pre-Made Foods',
            '/promotions' => 'Promotions',
        ] as $uri => $text) {
            $this->get($uri)->assertOk()->assertSee($text, false);
        }

        $this->post('/catalog/categories', [
            'category_name' => 'Signature Burgers',
            'order_by' => 5,
        ])->assertRedirect(route('catalog.categories.index'));
        $catId = (int) DB::table('tbl_food_menu_categories')
            ->where('company_id', 1)
            ->where('category_name', 'Signature Burgers')
            ->value('id');
        $this->assertGreaterThan(0, $catId);

        $this->put("/catalog/categories/{$catId}", [
            'category_name' => 'Craft Burgers',
            'order_by' => 2,
        ])->assertRedirect(route('catalog.categories.index'));
        $this->assertDatabaseHas('tbl_food_menu_categories', ['id' => $catId, 'category_name' => 'Craft Burgers']);

        $this->post('/catalog/units', [
            'unit_name' => 'Box',
            'description' => 'Packaged box unit',
        ])->assertRedirect(route('catalog.units.index'));
        $unitId = (int) DB::table('tbl_units')
            ->where('company_id', 1)
            ->where('unit_name', 'Box')
            ->value('id');
        $this->assertGreaterThan(0, $unitId);

        $this->post('/catalog/ingredient-categories', [
            'category_name' => 'Artisan Bakery',
            'description' => 'Buns and bread',
        ])->assertRedirect(route('catalog.ingredients.index'));
        $ingCatId = (int) DB::table('tbl_ingredient_categories')
            ->where('company_id', 1)
            ->where('category_name', 'Artisan Bakery')
            ->value('id');
        $this->assertGreaterThan(0, $ingCatId);

        $this->post('/catalog/ingredients', [
            'code' => 'ING-901',
            'name' => 'Brioche Bun',
            'category_id' => $ingCatId,
            'unit_id' => $unitId,
            'purchase_price' => 1.50,
            'alert_quantity' => 10,
            'conversion_rate' => 1,
        ])->assertRedirect(route('catalog.ingredients.index'));
        $ingId = (int) DB::table('tbl_ingredients')->where('company_id', 1)->where('code', 'ING-901')->value('id');
        $this->assertGreaterThan(0, $ingId);

        $this->post('/catalog/pre-made-foods', [
            'code' => 'PM-901',
            'name' => 'House Burger Sauce',
            'category_id' => $ingCatId,
            'unit_id' => $unitId,
            'purchase_price' => 4.25,
            'alert_quantity' => 3,
            'recipe' => [
                ['ingredient_id' => $ingId, 'consumption' => 0.25],
            ],
        ])->assertRedirect(route('catalog.pre-made-foods.index'));
        $pmId = (int) DB::table('tbl_ingredients')->where('company_id', 1)->where('code', 'PM-901')->value('id');
        $this->assertDatabaseHas('tbl_ingredients', ['id' => $pmId, 'ing_type' => 'Pre-made']);
        $this->assertDatabaseHas('tbl_premade_ingredients', ['pre_made_id' => $pmId, 'ingredient_id' => $ingId]);

        $this->post('/catalog/modifiers', [
            'name' => 'Truffle Sauce',
            'price' => 2.25,
        ])->assertRedirect(route('catalog.modifiers.index'));
        $modId = (int) DB::table('tbl_modifiers')->where('company_id', 1)->where('name', 'Truffle Sauce')->value('id');
        $this->assertGreaterThan(0, $modId);

        $this->post('/catalog/menus', [
            'code' => 'FM-901',
            'name' => 'Wagyu Zinger',
            'category_id' => $catId,
            'sale_price' => 14.50,
            'sale_price_take_away' => 15.00,
            'sale_price_delivery' => 16.50,
            'product_type' => 1,
            'veg_item' => 'Veg No',
            'beverage_item' => 'Beverage No',
        ])->assertRedirect(route('catalog'));

        $menuId = (int) DB::table('tbl_food_menus')
            ->where('company_id', 1)
            ->where('code', 'FM-901')
            ->value('id');
        $this->assertGreaterThan(0, $menuId);

        $this->put("/catalog/menus/{$menuId}", [
            'code' => 'FM-901',
            'name' => 'Wagyu Zinger Deluxe',
            'category_id' => $catId,
            'sale_price' => 15.25,
            'sale_price_take_away' => 15.75,
            'sale_price_delivery' => 17.25,
            'product_type' => 1,
            'veg_item' => 'Veg No',
            'beverage_item' => 'Beverage No',
        ])->assertRedirect(route('catalog'));
        $this->assertDatabaseHas('tbl_food_menus', ['id' => $menuId, 'name' => 'Wagyu Zinger Deluxe']);

        $this->post("/catalog/menus/{$menuId}/modifiers", [
            'modifier_ids' => [$modId],
        ])->assertRedirect(route('catalog'));
        $this->assertDatabaseHas('tbl_food_menus_modifiers', ['food_menu_id' => $menuId, 'modifier_id' => $modId]);

        $this->delete("/catalog/menus/{$menuId}")->assertRedirect(route('catalog'));
        $this->assertDatabaseHas('tbl_food_menus', ['id' => $menuId, 'del_status' => 'Deleted']);

        $this->post('/promotions', [
            'title' => 'Weekend Combo Deal',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'type' => 1,
            'discount' => '15%',
        ])->assertRedirect(route('promotions.index'));
        $promoId = (int) DB::table('tbl_promotions')->where('company_id', 1)->where('title', 'Weekend Combo Deal')->value('id');
        $this->assertGreaterThan(0, $promoId);

        $this->post("/promotions/{$promoId}/toggle")->assertRedirect(route('promotions.index'));
        $this->assertDatabaseHas('tbl_promotions', ['id' => $promoId, 'status' => 2]);
        $this->delete("/promotions/{$promoId}")->assertRedirect(route('promotions.index'));
        $this->assertDatabaseHas('tbl_promotions', ['id' => $promoId, 'del_status' => 'Deleted']);
    }

    public function test_inventory_operations_web_workflows(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin);

        foreach ([
            '/inventory' => 'Inventory',
            '/inventory/adjustments' => 'Stock Adjustments',
            '/inventory/wastes' => 'Waste Ledger',
            '/inventory/transfers' => 'Outlet Transfers',
            '/inventory/productions' => 'Pre-Made Productions',
        ] as $uri => $text) {
            $this->get($uri)->assertOk()->assertSee($text, false);
        }

        $ingredientId = (int) DB::table('tbl_ingredients')->where('company_id', 1)->where('del_status', 'Live')->value('id');
        $this->assertGreaterThan(0, $ingredientId);

        $this->post('/inventory/adjustments', [
            'items' => [
                [
                    'ingredient_id' => $ingredientId,
                    'consumption_amount' => 5,
                    'consumption_status' => 'Plus',
                ],
            ],
            'note' => 'Cycle count reconciliation',
        ])->assertRedirect(route('inventory.adjustments.index'));
        $adjId = (int) DB::table('tbl_inventory_adjustment')->where('outlet_id', 1)->where('note', 'Cycle count reconciliation')->value('id');
        $this->assertGreaterThan(0, $adjId);
        $this->delete("/inventory/adjustments/{$adjId}")->assertRedirect(route('inventory.adjustments.index'));
        $this->assertDatabaseHas('tbl_inventory_adjustment', ['id' => $adjId, 'del_status' => 'Deleted']);

        $this->post('/inventory/wastes', [
            'ingredient_id' => $ingredientId,
            'waste_amount' => 1,
            'note' => 'Prep trim waste',
        ])->assertRedirect(route('inventory.wastes.index'));

        $this->post('/inventory/productions', [
            'ingredient_id' => $ingredientId,
            'quantity_amount' => 3,
        ])->assertRedirect(route('inventory.productions.index'));

        $targetOutletId = (int) DB::table('tbl_outlets')
            ->where('company_id', 1)
            ->where('id', '!=', 1)
            ->where('del_status', 'Live')
            ->value('id');
        if ($targetOutletId === 0) {
            $targetOutletId = (int) DB::table('tbl_outlets')->insertGetId([
                'outlet_code' => 'BR-02',
                'outlet_name' => 'Branch Two',
                'company_id' => 1,
                'del_status' => 'Live',
                'active_status' => 'active',
            ]);
        }

        $this->post('/inventory/transfers', [
            'to_outlet_id' => $targetOutletId,
            'ingredient_id' => $ingredientId,
            'quantity_amount' => 2,
            'note' => 'Inter-branch dispatch',
        ])->assertRedirect(route('inventory.transfers.index'));

        $this->assertDatabaseHas('tbl_transfer', ['from_outlet_id' => 1, 'to_outlet_id' => $targetOutletId]);

        $this->post('/inventory/adjustments', [
            'note' => 'Multi-line adjustment',
            'items' => [
                ['ingredient_id' => $ingredientId, 'consumption_amount' => 2, 'consumption_status' => 'Plus'],
            ],
        ])->assertRedirect(route('inventory.adjustments.index'));
        $adjId = (int) DB::table('tbl_inventory_adjustment')->where('outlet_id', 1)->where('note', 'Multi-line adjustment')->value('id');
        $this->delete("/inventory/adjustments/{$adjId}")->assertRedirect(route('inventory.adjustments.index'));
        $this->assertDatabaseHas('tbl_inventory_adjustment', ['id' => $adjId, 'del_status' => 'Deleted']);
    }

    public function test_finance_dues_expenses_currencies_web_workflows(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin);

        foreach ([
            '/customers' => 'Customers',
            '/finance/customer-dues' => 'Customer Due Receive',
            '/finance/supplier-payments' => 'Supplier Due Payments',
            '/expenses' => 'Expenses',
            '/finance/currencies' => 'Currencies',
        ] as $uri => $text) {
            $this->get($uri)->assertOk()->assertSee($text, false);
        }

        $this->post('/customers', [
            'name' => 'Nadia Hassan',
            'phone' => '0551234567',
            'email' => 'nadia@zolo.test',
        ])->assertRedirect(route('customers.index'));
        $customerId = (int) DB::table('tbl_customers')->where('company_id', 1)->where('name', 'Nadia Hassan')->value('id');

        $this->put("/customers/{$customerId}", [
            'name' => 'Nadia Al-Hassan',
            'phone' => '0559876543',
            'email' => 'nadia@zolo.test',
            'default_discount' => '5%',
        ])->assertRedirect(route('customers.index'));
        $this->assertDatabaseHas('tbl_customers', ['id' => $customerId, 'name' => 'Nadia Al-Hassan']);

        $paymentId = (int) DB::table('tbl_payment_methods')->where('company_id', 1)->where('del_status', 'Live')->value('id');
        $supplierId = (int) DB::table('tbl_suppliers')->where('company_id', 1)->where('del_status', 'Live')->value('id');

        $this->post('/finance/customer-dues', [
            'customer_id' => $customerId,
            'payment_id' => $paymentId,
            'amount' => 25.00,
            'note' => 'Settle credit tab',
        ])->assertRedirect(route('finance.customer-dues.index'));
        $dueId = (int) DB::table('tbl_customer_due_receives')->where('company_id', 1)->where('customer_id', $customerId)->value('id');
        $this->assertGreaterThan(0, $dueId);

        $this->post('/finance/supplier-payments', [
            'supplier_id' => $supplierId,
            'payment_id' => $paymentId,
            'amount' => 45.00,
            'note' => 'Partial vendor settlement',
        ])->assertRedirect(route('finance.supplier-payments.index'));
        $spId = (int) DB::table('tbl_supplier_payments')->where('outlet_id', 1)->where('supplier_id', $supplierId)->value('id');
        $this->assertGreaterThan(0, $spId);

        $this->post('/expenses/categories', [
            'name' => 'Packaging Supplies',
            'description' => 'Takeaway bags and cups',
        ])->assertRedirect(route('expenses.index'));
        $expCatId = (int) DB::table('tbl_expense_items')->where('company_id', 1)->where('name', 'Packaging Supplies')->value('id');

        $this->post('/expenses', [
            'category_id' => $expCatId,
            'payment_id' => $paymentId,
            'amount' => 19.50,
            'note' => 'Cup sleeve restock',
        ])->assertRedirect(route('expenses.index'));
        $expId = (int) DB::table('tbl_expenses')->where('outlet_id', 1)->where('category_id', $expCatId)->value('id');
        $this->put("/expenses/{$expId}", [
            'category_id' => $expCatId,
            'payment_id' => $paymentId,
            'amount' => 22.00,
            'note' => 'Updated sleeve restock',
        ])->assertRedirect(route('expenses.index'));
        $this->assertDatabaseHas('tbl_expenses', ['id' => $expId, 'amount' => '22.00']);

        $this->post('/finance/currencies', [
            'currency' => 'SAR',
            'conversion_rate' => 3.75,
        ])->assertRedirect(route('finance.currencies.index'));
        $this->assertDatabaseHas('tbl_multiple_currencies', ['company_id' => 1, 'currency' => 'SAR']);

        $this->post('/finance/payment-methods', [
            'name' => 'Corporate Voucher',
            'order_by' => 9,
        ])->assertRedirect(route('finance.currencies.index'));
        $this->assertDatabaseHas('tbl_payment_methods', ['company_id' => 1, 'name' => 'Corporate Voucher']);

        $this->post('/finance/denominations', [
            'amount' => 500,
            'description' => '500 Note',
        ])->assertRedirect(route('finance.currencies.index'));
        $this->assertDatabaseHas('tbl_denominations', ['company_id' => 1, 'amount' => '500.00']);

        $this->post('/finance/delivery-partners', [
            'name' => 'Fleet Direct',
            'aggregator_tran_code' => 'FD-01',
        ])->assertRedirect(route('finance.currencies.index'));
        $this->assertDatabaseHas('tbl_delivery_partners', ['company_id' => 1, 'name' => 'Fleet Direct']);

        $this->delete("/finance/customer-dues/{$dueId}")->assertRedirect(route('finance.customer-dues.index'));
        $this->assertDatabaseHas('tbl_customer_due_receives', ['id' => $dueId, 'del_status' => 'Deleted']);
        $this->delete("/finance/supplier-payments/{$spId}")->assertRedirect(route('finance.supplier-payments.index'));
        $this->assertDatabaseHas('tbl_supplier_payments', ['id' => $spId, 'del_status' => 'Deleted']);

        $this->put("/customers/{$customerId}", [
            'name' => 'Nadia Hassan Updated',
            'phone' => '0559999999',
            'email' => 'nadia@zolo.test',
        ])->assertRedirect(route('customers.index'));
        $this->assertDatabaseHas('tbl_customers', ['id' => $customerId, 'name' => 'Nadia Hassan Updated']);

        $this->post('/finance/payment-methods', [
            'name' => 'Apple Pay',
            'order_by' => 4,
        ])->assertRedirect(route('finance.currencies.index'));
        $this->assertDatabaseHas('tbl_payment_methods', ['company_id' => 1, 'name' => 'Apple Pay']);

        $this->post('/finance/denominations', [
            'amount' => 200,
            'description' => '200 Note',
        ])->assertRedirect(route('finance.currencies.index'));
        $this->assertDatabaseHas('tbl_denominations', ['company_id' => 1, 'description' => '200 Note']);

        $this->post('/finance/delivery-partners', [
            'name' => 'House Rider',
            'aggregator_tran_code' => 'HR-01',
        ])->assertRedirect(route('finance.currencies.index'));
        $this->assertDatabaseHas('tbl_delivery_partners', ['company_id' => 1, 'name' => 'House Rider']);
    }

    public function test_workspace_admin_register_reservations_and_settings_workflows(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin);

        foreach ([
            '/outlets' => 'Outlets',
            '/tables' => 'Floor Layout',
            '/users' => 'Staff',
            '/roles' => 'Roles',
            '/attendance' => 'Attendance',
            '/register' => 'Cash Register',
            '/reservations' => 'Reservations',
            '/subscription' => 'Subscription & Billing',
            '/devices' => 'POS Devices & Offline Leases',
            '/settings' => 'System & ZATCA Settings',
        ] as $uri => $text) {
            $this->get($uri)->assertOk()->assertSee($text, false);
        }

        $this->post('/outlets/sub/area', ['area_name' => 'Patio Deck'])->assertRedirect(route('outlets'));
        $this->post('/outlets/sub/counter', ['name' => 'Express Counter 2'])->assertRedirect(route('outlets'));
        $this->post('/outlets/sub/printer', [
            'title' => 'Kitchen Thermal 80mm',
            'type' => 'network',
            'printer_ip_address' => '192.168.1.50',
        ])->assertRedirect(route('outlets'));
        $this->assertDatabaseHas('tbl_areas', ['company_id' => 1, 'area_name' => 'Patio Deck']);
        $this->assertDatabaseHas('tbl_counters', ['company_id' => 1, 'name' => 'Express Counter 2']);
        $this->assertDatabaseHas('tbl_printers', ['company_id' => 1, 'title' => 'Kitchen Thermal 80mm']);

        $this->post('/tables', ['name' => 'T-99', 'sit_capacity' => 6, 'position' => 'Patio'])->assertRedirect(route('tables'));
        $tableId = (int) DB::table('tbl_tables')->where('company_id', 1)->where('name', 'T-99')->value('id');
        $this->put("/tables/{$tableId}", ['name' => 'T-99 VIP', 'sit_capacity' => 8, 'position' => 'Window'])->assertRedirect(route('tables'));
        $this->assertDatabaseHas('tbl_tables', ['id' => $tableId, 'name' => 'T-99 VIP', 'sit_capacity' => '8']);
        $this->post("/tables/{$tableId}/qr")->assertRedirect(route('tables'))->assertSessionHas('issued_qr_url');

        $this->post('/roles', ['role_name' => 'Shift Supervisor'])->assertRedirect(route('roles.index'));
        $this->assertDatabaseHas('tenant_roles', ['company_id' => 1, 'name' => 'Shift Supervisor']);

        $this->post('/attendance/punch', ['action' => 'check_in'])->assertRedirect(route('attendance.index'));
        $this->post('/attendance/punch', ['action' => 'check_out'])->assertRedirect(route('attendance.index'));
        $this->assertDatabaseHas('tbl_attendance', ['company_id' => 1, 'employee_id' => $admin->id, 'is_closed' => 1]);

        $this->post('/reservations', [
            'name' => 'Omar Khaled',
            'phone' => '0509988776',
            'number_of_guest' => 4,
            'reservation_date' => '2026-12-20',
            'reservation_time' => '19:30',
        ])->assertRedirect(route('reservations.index'));
        $resId = (int) DB::table('tbl_reservations')->where('company_id', 1)->where('name', 'Omar Khaled')->value('id');
        $this->assertGreaterThan(0, $resId);
        $this->post("/reservations/{$resId}/status", ['status' => 'Seated'])->assertRedirect(route('reservations.index'));
        $this->assertDatabaseHas('tbl_reservations', ['id' => $resId, 'status' => 'Seated']);

        $counterId = (int) DB::table('tbl_counters')->where('company_id', 1)->where('del_status', 'Live')->value('id');
        if (DB::table('tbl_register')->where('company_id', 1)->where('outlet_id', 1)->where('register_status', 1)->exists()) {
            $this->post('/register/close', ['closing_balance' => 100])->assertRedirect(route('register'));
        }
        $this->post('/register/open', ['counter_id' => $counterId, 'opening_balance' => 250])->assertRedirect(route('register'));
        $this->assertDatabaseHas('tbl_register', ['company_id' => 1, 'outlet_id' => 1, 'register_status' => 1]);
        $this->post('/register/close', ['closing_balance' => 250])->assertRedirect(route('register'));

        $this->post('/settings', [
            'site_name' => 'Zolo Bistro Pro',
            'invoice_secondary_language' => 'arabic',
            'currency' => 'SAR',
            'collect_tax' => 'Yes',
            'tax_is_gst' => 'No',
            'sms_enabled' => true,
            'whatsapp_enabled' => false,
            'sms_sender_id' => 'ZOLOBIS',
            'zatca_environment' => 'sandbox',
        ])->assertRedirect(route('settings'));
        $this->assertDatabaseHas('tbl_companies', ['id' => 1, 'currency' => 'SAR']);
    }

    public function test_kitchen_cooking_status_and_cashier_rbac_restrictions(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin);

        $menuId = (int) DB::table('tbl_food_menus')->where('company_id', 1)->where('del_status', 'Live')->value('id');
        $this->assertGreaterThan(0, $menuId);

        $orderRes = $this->postJson('/api/v1/pos/running-orders', [
            'order_type' => 1,
            'items' => [['food_menu_id' => $menuId, 'qty' => 1]],
        ], ['X-Idempotency-Key' => 'kds-status-test-0001'])->assertCreated();

        $kitchenSaleId = (int) $orderRes->json('data.kitchen_sale_id');
        $detailId = (int) DB::table('tbl_kitchen_sales_details')
            ->where('sales_id', $kitchenSaleId)
            ->value('id');
        $this->assertGreaterThan(0, $detailId);

        $this->postJson("/api/v1/kitchen/items/{$detailId}/status", [
            'cooking_status' => 'In Progress',
        ])->assertOk();
        $this->assertDatabaseHas('tbl_kitchen_sales_details', ['id' => $detailId, 'cooking_status' => 'In Progress']);

        /** @var ZoloUser $cashier */
        $cashier = app(TenantContext::class)->runInSystemScope(static fn () => ZoloUser::query()->findOrFail(4));
        $this->actingAs($cashier);

        foreach ([
            '/catalog',
            '/catalog/categories',
            '/roles',
            '/outlets',
            '/users',
            '/settings',
            '/finance/currencies',
        ] as $restrictedPath) {
            $this->get($restrictedPath)->assertStatus(403);
        }
    }

    private function adminUser(): ZoloUser
    {
        /** @var ZoloUser $admin */
        $admin = app(TenantContext::class)->runInSystemScope(static fn () => ZoloUser::query()->findOrFail(2));

        return $admin;
    }
}
