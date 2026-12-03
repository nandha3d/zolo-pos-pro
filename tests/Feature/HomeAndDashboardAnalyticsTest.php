<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\TenantContext;
use Database\Seeders\IndianSampleRestaurantSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class HomeAndDashboardAnalyticsTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    public function test_home_renders_outlet_selector_and_switches_authorized_outlets(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin);

        // Add a second authorized outlet for Company 1 and grant the admin membership access
        $secondOutletId = (int) DB::table('tbl_outlets')->insertGetId([
            'public_id' => (string) Str::uuid(),
            'outlet_name' => 'Indiranagar Flagship',
            'outlet_code' => 'IND-02',
            'company_id' => 1,
            'active_status' => 'active',
            'status' => 'active',
            'del_status' => 'Live',
        ]);
        $membershipId = (int) DB::table('tenant_memberships')
            ->where('company_id', 1)
            ->where('user_id', $admin->id)
            ->value('id');
        DB::table('tenant_membership_outlets')->insertOrIgnore([
            'company_id' => 1,
            'membership_id' => $membershipId,
            'outlet_id' => $secondOutletId,
            'created_at' => now(),
        ]);

        // Add a foreign-tenant outlet to verify cross-tenant isolation
        $foreignOutletId = (int) DB::table('tbl_outlets')->insertGetId([
            'public_id' => (string) Str::uuid(),
            'outlet_name' => 'Rival Tenant Outlet',
            'outlet_code' => 'RIV-99',
            'company_id' => 999,
            'active_status' => 'active',
            'status' => 'active',
            'del_status' => 'Live',
        ]);

        $response = $this->get('/');
        $response->assertOk();
        $response->assertDontSee('Outlet access denied.', false);
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Home/Index')
            ->where('activeOutletId', 1)
            ->has('outlets', 3)
            ->where('outlets.2.outlet_name', 'Indiranagar Flagship'));

        // Switch active outlet within Company 1
        $this->post("/outlets/{$secondOutletId}/switch")->assertRedirect();
        $afterSwitch = $this->get('/');
        $afterSwitch->assertOk();
        $afterSwitch->assertInertia(fn (Assert $page): Assert => $page
            ->component('Home/Index')
            ->where('activeOutletId', $secondOutletId)
            ->where('tenant.outletId', $secondOutletId));

        // Switching to a foreign-tenant outlet must fail closed with 403
        $this->post("/outlets/{$foreignOutletId}/switch")->assertForbidden();
    }

    public function test_dashboard_renders_upgraded_analytics_and_granularity_filters(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin);

        $this->seed(IndianSampleRestaurantSeeder::class);

        $response = $this->get('/dashboard?granularity=week');
        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Dashboard/Index')
            ->where('filters.granularity', 'week')
            ->has('revenueSeries')
            ->has('quickLinks', 15)
            ->has('orderTypes', 3)
            ->has('operationalComparison', 6)
            ->has('topCustomers')
            ->has('customerReceivables')
            ->has('supplierPayables')
            ->has('monthlyComparison', 12));

        // Verify 50 Indian items seeded cleanly & idempotently
        $count = DB::table('tbl_food_menus')
            ->where('company_id', 1)
            ->where('code', 'like', 'IND-%')
            ->where('del_status', 'Live')
            ->count();
        $this->assertSame(50, $count);
    }

    public function test_pos_place_order_persists_and_returns_enriched_running_order(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin);

        $menuId = (int) DB::table('tbl_food_menus')
            ->where('company_id', 1)
            ->where('del_status', 'Live')
            ->value('id');
        $tableId = (int) DB::table('tbl_tables')
            ->where('company_id', 1)
            ->where('outlet_id', 1)
            ->where('del_status', 'Live')
            ->value('id');
        $modifierId = (int) DB::table('tbl_modifiers')->insertGetId([
            'name' => 'Extra Ghee',
            'price' => 25,
            'description' => 'Extra ghee topping',
            'user_id' => $admin->id,
            'company_id' => 1,
            'del_status' => 'Live',
        ]);

        $saveResponse = $this->withHeaders([
            'X-Idempotency-Key' => (string) Str::uuid(),
        ])->postJson('/api/v1/pos/running-orders', [
            'order_type' => 1,
            'table_id' => $tableId > 0 ? $tableId : null,
            'items' => [
                [
                    'food_menu_id' => $menuId,
                    'qty' => 2,
                    'menu_note' => 'Less spicy',
                    'modifiers' => [['modifier_id' => $modifierId]],
                ],
            ],
        ]);

        $saveResponse->assertCreated();
        $kitchenSaleId = (int) $saveResponse->json('data.kitchen_sale_id');
        $this->assertGreaterThan(0, $kitchenSaleId);

        // Legacy flat modifier id array must also be accepted cleanly without HTTP 422
        $legacyModResponse = $this->withHeaders([
            'X-Idempotency-Key' => (string) Str::uuid(),
        ])->postJson('/api/v1/pos/running-orders', [
            'order_type' => 2,
            'items' => [
                [
                    'food_menu_id' => $menuId,
                    'qty' => 1,
                    'modifiers' => [$modifierId],
                ],
            ],
        ]);
        $legacyModResponse->assertCreated();

        $pullResponse = $this->getJson('/api/v1/pos/sync/running-orders');
        $pullResponse->assertOk();
        $orders = $pullResponse->json('data');
        $this->assertIsArray($orders);
        $matched = collect($orders)->firstWhere('id', $kitchenSaleId);
        $this->assertNotNull($matched);
        $this->assertSame(1, count($matched['items']));
        $this->assertSame('Less spicy', $matched['items'][0]['menu_note']);
    }

    private function adminUser(): ZoloUser
    {
        /** @var ZoloUser $admin */
        $admin = app(TenantContext::class)->runInSystemScope(static fn () => ZoloUser::query()->findOrFail(2));

        return $admin;
    }
}
