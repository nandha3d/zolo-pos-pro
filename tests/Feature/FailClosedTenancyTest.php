<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Outlet\Models\Outlet;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class FailClosedTenancyTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    public function test_missing_tenant_context_fails_closed_for_eloquent_reads_and_writes(): void
    {
        /** @var TenantContext $context */
        $context = app(TenantContext::class);
        $context->clear();

        $this->assertCount(0, ZoloUser::query()->get());
        $this->assertCount(0, Outlet::query()->get());

        $this->expectException(AuthorizationException::class);
        Outlet::query()->create([
            'outlet_name' => 'Unscoped Leak',
            'company_id' => 1,
            'active_status' => 'active',
            'del_status' => 'Live',
        ]);
    }

    public function test_malformed_and_conflicting_scope_headers_are_rejected_and_context_is_cleared(): void
    {
        $res = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'admin@zolo.test',
            'password' => 'ZoloPass123!',
            'device_name' => 'f02-test',
        ])->assertOk();
        $token = (string) $res->json('token');

        $this->withToken($token)->withHeader('X-Company-Id', 'not-an-int')->getJson('/api/v1/auth/me')->assertStatus(422);
        $this->flushHeaders();

        $this->withToken($token)->withHeader('X-Company-Id', '0')->getJson('/api/v1/auth/me')->assertStatus(422);
        $this->flushHeaders();

        $this->withToken($token)
            ->withHeader('X-Outlet-Id', '1')
            ->postJson('/api/v1/auth/me?outlet_id=2')
            ->assertStatus(405); // verify route method; test on GET with query
        $this->flushHeaders();

        $this->withToken($token)
            ->withHeader('X-Outlet-Id', '1')
            ->getJson('/api/v1/outlets?outlet_id=2')
            ->assertStatus(403);
        $this->flushHeaders();

        $this->assertNull(app(TenantContext::class)->companyId());
        $this->assertNull(app(TenantContext::class)->outletId());
    }

    public function test_revoked_membership_denies_access_immediately_and_empty_outlet_assignment_fails_closed(): void
    {
        $login = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'cashier@zolo.test',
            'password' => 'ZoloPass123!',
            'device_name' => 'cashier-f02',
        ])->assertOk();
        $token = (string) $login->json('token');

        // Remove all outlet assignments for cashier membership (user 4, company 1)
        $membershipId = (int) DB::table('tenant_memberships')
            ->where('company_id', 1)
            ->where('user_id', 4)
            ->value('id');
        DB::table('tenant_membership_outlets')->where('membership_id', $membershipId)->delete();

        $this->withToken($token)->getJson('/api/v1/pos/catalog')->assertStatus(403);

        // Restore outlet assignment, then revoke membership
        DB::table('tenant_membership_outlets')->insert([
            'company_id' => 1,
            'membership_id' => $membershipId,
            'outlet_id' => 1,
            'created_at' => now(),
        ]);
        $this->withToken($token)->getJson('/api/v1/pos/catalog')->assertOk();

        DB::table('tenant_memberships')->where('id', $membershipId)->update([
            'state' => 'revoked',
            'revoked_at' => now(),
        ]);
        $this->withToken($token)->getJson('/api/v1/pos/catalog')->assertStatus(403);
    }

    public function test_grant_ceiling_prevents_role_escalation(): void
    {
        // Give manager@zolo.test (user 3, role 1) permission to add roles (module 285, add) without settings update
        $permAddRole = DB::table('tenant_permissions')
            ->where('legacy_parent_id', 285)
            ->where('action_name', 'add')
            ->value('id');
        $tenantRole1 = (int) DB::table('tenant_roles')
            ->where('company_id', 1)
            ->where('legacy_role_id', 1)
            ->value('id');

        if ($permAddRole !== null && $tenantRole1 > 0) {
            DB::table('tenant_role_permissions')->insertOrIgnore([
                'company_id' => 1,
                'role_id' => $tenantRole1,
                'permission_id' => (int) $permAddRole,
                'created_at' => now(),
            ]);
        }

        $login = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'manager@zolo.test',
            'password' => 'ZoloPass123!',
            'device_name' => 'mgr-f02',
        ])->assertOk();
        $token = (string) $login->json('token');

        // Attempt to create a role containing Settings Update (module 31, child 33) which manager lacks
        $this->withToken($token)->postJson('/api/v1/roles', [
            'role_name' => 'Escalated Role',
            'permissions' => [
                ['parent_id' => 31, 'child_id' => 33],
            ],
        ])->assertStatus(403);
    }
}
