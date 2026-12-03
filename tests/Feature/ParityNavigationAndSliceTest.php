<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\NavigationRegistry;
use App\Domain\Identity\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class ParityNavigationAndSliceTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    public function test_parity_check_command_passes(): void
    {
        $this->artisan('zolo:parity:check', ['--allow-open' => true])->assertSuccessful();
    }

    public function test_navigation_registry_renders_grouped_sidebar_and_hides_restricted_items_for_cashier(): void
    {
        /** @var ZoloUser $admin */
        $admin = app(TenantContext::class)->runInSystemScope(static fn () => ZoloUser::query()->findOrFail(2));
        /** @var ZoloUser $cashier */
        $cashier = app(TenantContext::class)->runInSystemScope(static fn () => ZoloUser::query()->findOrFail(4));

        $registry = app(NavigationRegistry::class);
        $adminSections = $registry->forUser($admin);
        $cashierSections = $registry->forUser($cashier);

        $this->assertNotEmpty($adminSections);
        $this->actingAs($admin);
        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard/Index')
                ->where('recentSalesHeading', 'Recent Sales')
                ->where('navigationSections.0.heading', 'COMMON USAGES')
                ->where('navigationSections.3.heading', 'PURCHASE / EXPENSE'));

        $cashierJson = json_encode($cashierSections, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('"route":"users"', $cashierJson);
        $this->assertStringNotContainsString('"route":"suppliers.index"', $cashierJson);
    }

    public function test_vertical_slice_suppliers_purchases_customers_expenses_and_reports_work(): void
    {
        /** @var ZoloUser $admin */
        $admin = app(TenantContext::class)->runInSystemScope(static fn () => ZoloUser::query()->findOrFail(2));
        $this->actingAs($admin);

        // Supplier list + store (Inertia/React/shadcn pilot)
        $this->get('/suppliers')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Suppliers/Index')
                ->where('canAdd', true)
                ->has('suppliers'))
            ->assertSee('Fresh Foods Supply');
        $this->get('/finance/customer-dues')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Finance/CustomerDues')
                ->where('canAdd', true));
        $this->post('/suppliers', [
            'name' => 'Test Beverage Vendor',
            'contact_person' => 'Ali',
            'phone' => '+15551230001',
            'email' => 'vendor@example.test',
        ])->assertRedirect('/suppliers');
        $this->assertDatabaseHas('tbl_suppliers', ['name' => 'Test Beverage Vendor', 'company_id' => 1]);

        // Purchase list + store
        $supplierId = (int) DB::table('tbl_suppliers')->where('company_id', 1)->value('id');
        $ingredientId = (int) DB::table('tbl_ingredients')->where('company_id', 1)->value('id');
        $this->get('/purchases')->assertOk()->assertSee('Purchase History');
        $this->get('/purchases/create')->assertOk()->assertSee('Record purchase');
        $this->post('/purchases', [
            'supplier_id' => $supplierId,
            'client_operation_id' => (string) Str::uuid(),
            'items' => [['ingredient_id' => $ingredientId, 'quantity_amount' => 5, 'unit_price' => '12.50']],
            'paid' => 62.50,
            'note' => 'Vertical slice intake',
        ])->assertRedirectContains('/purchases/');
        $this->assertDatabaseHas('tbl_purchase', ['supplier_id' => $supplierId, 'note' => 'Vertical slice intake']);

        // Customers + Expenses (Inertia/React/shadcn)
        $this->get('/customers')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Finance/Customers')
                ->where('heading', 'Customer List'));
        $this->get('/expenses')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Finance/Expenses')
                ->where('heading', 'Expenses'));

        // 36-Report Explorer routes (Inertia/React/shadcn)
        $this->get('/reports')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Reports/Index')
                ->where('heading', 'Report Explorer')
                ->has('reportOptions'));
        $this->get('/reports/z-report')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Reports/Show')
                ->where('reportKey', 'z-report'));
        $this->get('/reports/profit-loss')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Reports/Show')
                ->where('reportKey', 'profit-loss')
                ->where('report.title', 'Profit & Loss Report'));
    }

    public function test_cashier_denied_direct_access_to_suppliers_and_purchases(): void
    {
        /** @var ZoloUser $cashier */
        $cashier = app(TenantContext::class)->runInSystemScope(static fn () => ZoloUser::query()->findOrFail(4));
        $this->actingAs($cashier);

        $this->get('/suppliers')->assertStatus(403);
        $this->get('/purchases')->assertStatus(403);
    }
}
