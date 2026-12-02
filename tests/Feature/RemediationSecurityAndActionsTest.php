<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\LegacyPasswordAdapter;
use App\Domain\Identity\Services\QrTokenService;
use App\Domain\Identity\Services\TenantBackfillService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Orders\Actions\GetPosCatalogAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class RemediationSecurityAndActionsTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    public function test_online_order_fails_closed_without_verified_storefront_or_token(): void
    {
        DB::table('tbl_companies')->where('id', 1)->update([
            'business_name' => 'Secret Kitchen One',
            'slug' => 'secret-kitchen-one',
            'sos_enable_online_order' => 'Yes',
            'lifecycle_status' => 'active',
        ]);

        // Plain /online-order must never expose tenant 1 name or menu items
        $this->get('/online-order')
            ->assertOk()
            ->assertDontSee('Secret Kitchen One')
            ->assertSee('No published menu items');

        // Unknown storefront or bad token fails closed
        $this->get('/online-order?storefront=does-not-exist')->assertNotFound();
        $this->get('/online-order?token=invalid-token-123')->assertForbidden();

        // Explicit verified storefront slug resolves that company only
        $this->get('/online-order?storefront=secret-kitchen-one')
            ->assertOk()
            ->assertSee('Secret Kitchen One');

        // Explicit QR token resolves that company only
        /** @var QrTokenService $qr */
        $qr = app(QrTokenService::class);
        $token = $qr->issue('online_order', 1, 1);
        $this->get('/online-order?token='.$token)
            ->assertOk()
            ->assertSee('Secret Kitchen One');
    }

    public function test_web_store_user_enforces_grant_ceiling_tenant_role_scope_and_outlet_membership(): void
    {
        $restricted = $this->createStaffWithPermissions(1, 1, [
            ['module_id' => 291, 'action' => 'view'],
            ['module_id' => 291, 'action' => 'add'],
            ['module_id' => 73, 'action' => 'pos_1'],
        ]);

        $withinCeilingRoleId = $this->createTenantRoleWithPermissions(1, 'Counter Cashier Only', [
            ['module_id' => 73, 'action' => 'pos_1'],
        ]);
        $elevatedRoleId = $this->createTenantRoleWithPermissions(1, 'Finance Manager', [
            ['module_id' => 291, 'action' => 'add'],
            ['module_id' => 151, 'action' => 'add'],
        ]);
        $foreignCompanyId = $this->createSecondCompanyWithOutlet('Foreign Bistro');
        $foreignRoleId = $this->createTenantRoleWithPermissions($foreignCompanyId, 'Foreign Cashier', [
            ['module_id' => 73, 'action' => 'pos_1'],
        ]);

        $this->actingAs($restricted);

        // Escalation above actor grant ceiling blocked (403)
        $this->post('/users', [
            'full_name' => 'Escalate Attempt',
            'phone' => '0500001111',
            'email_address' => 'escalate@zolo.test',
            'password' => 'StrongPass#2026',
            'designation' => 'Manager',
            'role_id' => $elevatedRoleId,
        ])->assertForbidden();
        $this->assertDatabaseMissing('tbl_users', ['email_address' => 'escalate@zolo.test']);

        // Foreign company role blocked (403)
        $this->post('/users', [
            'full_name' => 'Cross Tenant Role',
            'phone' => '0500001112',
            'email_address' => 'crossrole@zolo.test',
            'password' => 'StrongPass#2026',
            'designation' => 'Cashier',
            'role_id' => $foreignRoleId,
        ])->assertForbidden();
        $this->assertDatabaseMissing('tbl_users', ['email_address' => 'crossrole@zolo.test']);

        // Cross-outlet assignment blocked (403)
        $secondOutlet = $this->createExtraOutlet(1, 'Branch Two');
        $this->post('/users', [
            'full_name' => 'Cross Outlet',
            'phone' => '0500001113',
            'email_address' => 'crossoutlet@zolo.test',
            'password' => 'StrongPass#2026',
            'designation' => 'Cashier',
            'role_id' => $withinCeilingRoleId,
            'outlet_id' => $secondOutlet,
        ])->assertForbidden();

        // Role within actor's grant ceiling on actor's authorized outlet succeeds
        $this->post('/users', [
            'full_name' => 'Valid Cashier',
            'phone' => '0500001114',
            'email_address' => 'validcashier@zolo.test',
            'password' => 'StrongPass#2026',
            'designation' => 'Cashier',
            'role_id' => $withinCeilingRoleId,
        ])->assertRedirect(route('users'));

        $this->assertDatabaseHas('tbl_users', ['company_id' => 1, 'email_address' => 'validcashier@zolo.test']);
        $this->assertDatabaseHas('zolo_outbox_events', ['company_id' => 1, 'event_type' => 'identity.user.provisioned']);
    }

    public function test_tables_and_reservations_enforce_dedicated_rbac_and_outlet_scoped_area(): void
    {
        $restricted = $this->createStaffWithPermissions(1, 1, [
            ['module_id' => 67, 'action' => 'view'],
        ]);

        $this->actingAs($restricted);
        $this->get('/tables')->assertForbidden();
        $this->post('/tables', ['name' => 'Blocked T1', 'sit_capacity' => 4])->assertForbidden();
        $tableId = (int) DB::table('tbl_tables')->where('company_id', 1)->where('outlet_id', 1)->where('del_status', 'Live')->value('id');
        if ($tableId > 0) {
            $this->post("/tables/{$tableId}/qr")->assertForbidden();
        }
        $this->get('/reservations')->assertForbidden();
        $this->post('/reservations', [
            'name' => 'Blocked Res',
            'phone' => '0551112233',
            'number_of_guest' => 2,
            'reservation_date' => now()->addDay()->format('Y-m-d'),
            'reservation_time' => '19:00',
        ])->assertForbidden();

        // Admin cannot bind a table to another outlet's area
        $admin = $this->adminUser();
        $otherOutlet = $this->createExtraOutlet(1, 'Outlet B');
        $otherAreaId = (int) DB::table('tbl_areas')->insertGetId([
            'area_name' => 'Outlet B Patio',
            'outlet_id' => $otherOutlet,
            'company_id' => 1,
            'del_status' => 'Live',
        ]);

        $this->actingAs($admin);
        $this->from('/tables')
            ->post('/tables', [
                'name' => 'Cross Area Table',
                'sit_capacity' => 4,
                'area' => $otherAreaId,
            ])
            ->assertSessionHasErrors('area');
        $this->assertDatabaseMissing('tbl_tables', ['name' => 'Cross Area Table']);
    }

    public function test_outlets_subresources_enforce_distinct_rbac_and_ssrf_printer_guard(): void
    {
        $viewOnly = $this->createStaffWithPermissions(1, 1, [
            ['module_id' => 67, 'action' => 'view'],
        ]);

        $this->actingAs($viewOnly);
        $this->post('/outlets/sub/area', ['area_name' => 'No Perm Area'])->assertForbidden();
        $this->post('/outlets/sub/counter', ['name' => 'No Perm Counter'])->assertForbidden();
        $this->post('/outlets/sub/printer', ['title' => 'No Perm Printer', 'type' => 'network'])->assertForbidden();

        $admin = $this->adminUser();
        $this->actingAs($admin);

        foreach (['127.0.0.1', '169.254.169.254', '::1'] as $blockedIp) {
            $this->from('/outlets')
                ->post('/outlets/sub/printer', [
                    'title' => 'SSRF Printer '.$blockedIp,
                    'type' => 'network',
                    'printer_ip_address' => $blockedIp,
                ])
                ->assertSessionHasErrors('printer_ip_address');
            $this->assertDatabaseMissing('tbl_printers', ['title' => 'SSRF Printer '.$blockedIp]);
        }

        $this->from('/outlets')
            ->post('/outlets/sub/printer', [
                'title' => 'Unsafe Scheme Printer',
                'type' => 'network',
                'path' => 'http://127.0.0.1:8080/ssrf',
            ])
            ->assertSessionHasErrors('url');

        // Valid private LAN thermal printer succeeds
        $this->post('/outlets/sub/printer', [
            'title' => 'Kitchen LAN Printer',
            'type' => 'network',
            'printer_ip_address' => '192.168.10.55',
        ])->assertRedirect(route('outlets'));
        $this->assertDatabaseHas('tbl_printers', ['company_id' => 1, 'title' => 'Kitchen LAN Printer', 'printer_ip_address' => '192.168.10.55']);
    }

    public function test_customer_dues_and_supplier_payments_use_atomic_sequence_and_company_payment_validation(): void
    {
        $admin = $this->adminUser();
        $foreignCompanyId = $this->createSecondCompanyWithOutlet('Company Two');
        $foreignPaymentId = (int) DB::table('tbl_payment_methods')->insertGetId([
            'name' => 'Company Two Cash',
            'description' => '',
            'user_id' => $admin->id,
            'company_id' => $foreignCompanyId,
            'del_status' => 'Live',
        ]);

        $customerId = (int) DB::table('tbl_customers')->where('company_id', 1)->where('del_status', 'Live')->value('id');
        $supplierId = (int) DB::table('tbl_suppliers')->where('company_id', 1)->where('del_status', 'Live')->value('id');
        $paymentId = (int) DB::table('tbl_payment_methods')->where('company_id', 1)->where('del_status', 'Live')->value('id');

        $this->actingAs($admin);

        // Cross-company payment_id rejected on Web
        $this->from('/finance/customer-dues')
            ->post('/finance/customer-dues', [
                'customer_id' => $customerId,
                'payment_id' => $foreignPaymentId,
                'amount' => '12.345',
            ])
            ->assertSessionHasErrors('payment_id');

        $this->from('/finance/supplier-payments')
            ->post('/finance/supplier-payments', [
                'supplier_id' => $supplierId,
                'payment_id' => $foreignPaymentId,
                'amount' => '20.00',
            ])
            ->assertSessionHasErrors('payment_id');

        // Web submission uses atomic sequence and BCMath rounding (12.345 -> 12.35)
        $this->post('/finance/customer-dues', [
            'customer_id' => $customerId,
            'payment_id' => $paymentId,
            'amount' => '12.345',
            'note' => 'First web receipt',
        ])->assertRedirect(route('finance.customer-dues.index'));

        $firstRef = (string) DB::table('tbl_customer_due_receives')
            ->where('company_id', 1)
            ->orderByDesc('id')
            ->value('reference_no');
        $this->assertNotSame('', $firstRef);

        // API idempotent replay and conflict check
        $this->sanctumTokenFor($admin);
        $opKey = 'op-'.Str::uuid()->toString();
        $firstApi = $this->withHeader('X-Idempotency-Key', $opKey)
            ->postJson('/api/v1/finance/customer-due-receives', [
                'customer_id' => $customerId,
                'payment_id' => $paymentId,
                'amount' => 15.50,
                'note' => 'API receipt',
            ])->assertCreated();

        $secondRef = (string) $firstApi->json('data.reference_no');
        $this->assertNotSame($firstRef, $secondRef);

        // Exact replay returns 201 cached response without creating another row
        $beforeCount = (int) DB::table('tbl_customer_due_receives')->where('company_id', 1)->count();
        $this->withHeader('X-Idempotency-Key', $opKey)
            ->postJson('/api/v1/finance/customer-due-receives', [
                'customer_id' => $customerId,
                'payment_id' => $paymentId,
                'amount' => 15.50,
                'note' => 'API receipt',
            ])->assertCreated()
            ->assertHeader('X-Idempotent-Replay', 'true');
        $afterCount = (int) DB::table('tbl_customer_due_receives')->where('company_id', 1)->count();
        $this->assertSame($beforeCount, $afterCount);

        // Divergent payload with same idempotency key returns 409
        $this->withHeader('X-Idempotency-Key', $opKey)
            ->postJson('/api/v1/finance/customer-due-receives', [
                'customer_id' => $customerId,
                'payment_id' => $paymentId,
                'amount' => 99.00,
                'note' => 'Tampered amount',
            ])->assertStatus(409);

        // Cross-company payment_id rejected on API supplier payment
        $this->withHeader('X-Idempotency-Key', 'sup-'.Str::uuid()->toString())
            ->postJson('/api/v1/finance/supplier-payments', [
                'supplier_id' => $supplierId,
                'payment_id' => $foreignPaymentId,
                'amount' => 50,
            ])->assertStatus(422);
    }

    public function test_catalog_preserves_distinct_channel_prices_and_invalidates_all_company_outlets(): void
    {
        $admin = $this->adminUser();
        $secondOutlet = $this->createExtraOutlet(1, 'Airport Kiosk');
        $categoryId = (int) DB::table('tbl_food_menu_categories')->where('company_id', 1)->where('del_status', 'Live')->value('id');

        /** @var GetPosCatalogAction $posCatalog */
        $posCatalog = app(GetPosCatalogAction::class);
        $beforeSecondOutlet = $posCatalog->execute(1, $secondOutlet);
        $beforeCount = count($beforeSecondOutlet['food_menus']);

        $this->actingAs($admin);
        $this->post('/catalog/menus', [
            'code' => 'CH-901',
            'name' => 'Channel Priced Pasta',
            'category_id' => $categoryId,
            'sale_price' => '12.345',
            'sale_price_take_away' => '13.50',
            'sale_price_delivery' => '15.75',
        ])->assertRedirect(route('catalog'));

        $menu = DB::table('tbl_food_menus')->where('company_id', 1)->where('code', 'CH-901')->first();
        $this->assertNotNull($menu);
        $this->assertEqualsWithDelta(12.35, (float) $menu->sale_price, 0.001);
        $this->assertEqualsWithDelta(13.50, (float) $menu->sale_price_take_away, 0.001);
        $this->assertEqualsWithDelta(15.75, (float) $menu->sale_price_delivery, 0.001);

        // Cache invalidated for secondary outlet too
        $afterSecondOutlet = $posCatalog->execute(1, $secondOutlet);
        $this->assertCount($beforeCount + 1, $afterSecondOutlet['food_menus']);
    }

    private function adminUser(): ZoloUser
    {
        /** @var ZoloUser $admin */
        $admin = app(TenantContext::class)->runInSystemScope(static fn () => ZoloUser::query()->findOrFail(2));

        return $admin;
    }

    private function createSecondCompanyWithOutlet(string $name): int
    {
        $companyId = (int) DB::table('tbl_companies')->insertGetId([
            'public_id' => (string) Str::uuid(),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'business_name' => $name,
            'currency' => '$',
            'currency_code' => 'USD',
            'precision' => '2',
            'del_status' => 'Live',
            'is_active' => 1,
            'lifecycle_status' => 'active',
        ]);

        DB::table('tbl_outlets')->insert([
            'public_id' => (string) Str::uuid(),
            'outlet_name' => $name.' Main',
            'outlet_code' => 'OUT-'.strtoupper(Str::random(4)),
            'company_id' => $companyId,
            'active_status' => 'active',
            'del_status' => 'Live',
        ]);

        return $companyId;
    }

    private function createExtraOutlet(int $companyId, string $name): int
    {
        return (int) DB::table('tbl_outlets')->insertGetId([
            'public_id' => (string) Str::uuid(),
            'outlet_name' => $name,
            'outlet_code' => 'OUT-'.strtoupper(Str::random(4)),
            'company_id' => $companyId,
            'active_status' => 'active',
            'del_status' => 'Live',
        ]);
    }

    /**
     * @param  array<int, array{module_id: int, action: string}>  $permissions
     */
    private function createTenantRoleWithPermissions(int $companyId, string $roleName, array $permissions): int
    {
        return app(TenantContext::class)->runInSystemScope(static function () use ($companyId, $roleName, $permissions): int {
            $legacyRole = Role::query()->create([
                'role_name' => $roleName,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);

            $tenantRoleId = (int) DB::table('tenant_roles')->insertGetId([
                'company_id' => $companyId,
                'legacy_role_id' => $legacyRole->id,
                'name' => $roleName,
                'slug' => Str::slug($roleName, '_').'_'.$legacyRole->id,
                'is_system' => false,
                'grant_ceiling_version' => 1,
                'del_status' => 'Live',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($permissions as $perm) {
                $permId = DB::table('tenant_permissions')
                    ->where('legacy_parent_id', $perm['module_id'])
                    ->where('action_name', $perm['action'])
                    ->value('id');
                if ($permId !== null) {
                    DB::table('tenant_role_permissions')->insert([
                        'company_id' => $companyId,
                        'role_id' => $tenantRoleId,
                        'permission_id' => (int) $permId,
                    ]);
                }
            }

            return $legacyRole->id;
        });
    }

    /**
     * @param  array<int, array{module_id: int, action: string}>  $permissions
     */
    private function createStaffWithPermissions(int $companyId, int $outletId, array $permissions): ZoloUser
    {
        $legacyRoleId = $this->createTenantRoleWithPermissions($companyId, 'Restricted '.Str::random(5), $permissions);
        /** @var LegacyPasswordAdapter $passwords */
        $passwords = app(LegacyPasswordAdapter::class);
        /** @var TenantBackfillService $backfill */
        $backfill = app(TenantBackfillService::class);

        return app(TenantContext::class)->runInSystemScope(static function () use ($companyId, $outletId, $legacyRoleId, $passwords, $backfill): ZoloUser {
            $user = ZoloUser::query()->create([
                'full_name' => 'Staff '.Str::random(5),
                'phone' => '050'.random_int(1000000, 9999999),
                'email_address' => 'staff_'.Str::lower(Str::random(6)).'@zolo.test',
                'password' => $passwords->hashPassword('StaffPass#2026'),
                'password_algo' => 'argon2id',
                'designation' => 'Staff',
                'will_login' => 'Yes',
                'role' => 'User',
                'role_id' => $legacyRoleId,
                'outlet_id' => $outletId,
                'outlets' => (string) $outletId,
                'company_id' => $companyId,
                'active_status' => 'Active',
                'del_status' => 'Live',
            ]);

            $backfill->provisionUserMembership($companyId, $user->id, $legacyRoleId, [$outletId], false, false, 'active');

            return $user;
        });
    }

    private function sanctumTokenFor(ZoloUser $user): void
    {
        $token = $user->createToken('test-token')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Company-Id', (string) $user->company_id)
            ->withHeader('X-Outlet-Id', (string) $user->outlet_id);
    }
}
