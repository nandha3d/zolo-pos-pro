<?php

namespace Tests\Feature;

use App\Domain\Platform\Services\PlatformRbacService;
use App\Domain\Platform\Services\PlatformTotpService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class PlatformPortalIsolationTest extends TestCase
{
    use UsesBaselineDatabase;

    public function test_platform_bootstrap_and_isolated_auth_mfa_and_cross_guard_denial(): void
    {
        $this->artisan('platform:bootstrap-owner', [
            '--email' => 'owner@zolo-platform.test',
            '--name' => 'Root Operator',
            '--password' => 'PlatformOwnerPass123!',
        ])->assertExitCode(0);

        // Re-running without --break-glass is denied
        $this->artisan('platform:bootstrap-owner', [
            '--email' => 'owner2@zolo-platform.test',
            '--name' => 'Second Owner',
            '--password' => 'PlatformOwnerPass123!',
        ])->assertExitCode(1);

        // Tenant login cannot access platform routes
        $tenantLogin = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'admin@zolo.test',
            'password' => 'ZoloPass123!',
        ])->assertOk();
        $tenantToken = (string) $tenantLogin->json('token');

        $this->withToken($tenantToken)
            ->getJson('/platform/api/v1/dashboard')
            ->assertStatus(401);
        $this->flushHeaders();

        // Platform login succeeds but blocks dashboard until MFA is verified
        $loginRes = $this->postJson('/platform/api/v1/auth/login', [
            'email' => 'owner@zolo-platform.test',
            'password' => 'PlatformOwnerPass123!',
        ])->assertOk();

        $loginRes->assertJson(['authenticated' => true, 'mfa_required' => true]);
        $cookies = $loginRes->headers->getCookies();
        $cookieNames = array_map(static fn ($c): string => $c->getName(), $cookies);
        $this->assertContains('zolo-platform-session', $cookieNames);

        // Before MFA: blocked
        $this->getJson('/platform/api/v1/dashboard')->assertStatus(403)->assertJson(['mfa_required' => true]);

        // Verify valid TOTP code
        $userId = (int) DB::table('platform_users')->where('email', 'owner@zolo-platform.test')->value('id');
        $encryptedSecret = (string) DB::table('platform_mfa_factors')->where('platform_user_id', $userId)->value('secret_encrypted');
        $secret = Crypt::decryptString($encryptedSecret);
        $totp = app(PlatformTotpService::class)->computeCurrentCode($secret);

        $this->postJson('/platform/api/v1/auth/mfa/verify', ['code' => $totp])
            ->assertOk()
            ->assertJson(['mfa_verified' => true]);

        // Platform dashboard now returns real aggregates without PII
        $dash = $this->getJson('/platform/api/v1/dashboard')->assertOk();
        $dash->assertJsonStructure(['tenants_total', 'outlets_total', 'devices', 'pending_approvals', 'queue']);
        $this->assertGreaterThanOrEqual(2, (int) $dash->json('tenants_total'));

        // Cross-guard check: active platform session does NOT authenticate tenant API
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_two_person_approval_no_self_approval_hash_mismatch_and_support_session_revocation(): void
    {
        $totp = app(PlatformTotpService::class);
        $rbac = app(PlatformRbacService::class);

        $op1Id = $this->createPlatformOperator('ops1@zolo-platform.test', 'Ops One', 'operations', $totp, $rbac);
        $op2Id = $this->createPlatformOperator('ops2@zolo-platform.test', 'Ops Two', 'operations', $totp, $rbac);
        $supportId = $this->createPlatformOperator('sup1@zolo-platform.test', 'Support One', 'support', $totp, $rbac);

        // Support cannot publish plans or read redacted audit exports (role matrix least-privilege)
        $this->signInPlatformWithMfa($supportId, 'sup1@zolo-platform.test', 'SupportPass123!', $totp);
        $this->getJson('/platform/api/v1/audit-events')->assertStatus(403);
        $this->postJson('/platform/api/v1/plans/1/publish')->assertStatus(403);

        // Support requests a tenant diagnostic support session -> returns 202 pending approval
        $supReq = $this->postJson('/platform/api/v1/support-sessions', [
            'company_id' => 1,
            'ticket_reference' => 'TICKET-404',
            'reason' => 'Investigate printer spool timeout on counter 1',
            'idempotency_key' => 'sup-req-1001',
        ])->assertStatus(202);

        $sessionUuid = (string) $supReq->json('session_uuid');
        $approvalUuid = (string) $supReq->json('approval_request.request_uuid');
        $requestHash = (string) $supReq->json('approval_request.request_hash');

        // Without tenant consent, even ops2 cannot activate the support session
        $this->signInPlatformWithMfa($op2Id, 'ops2@zolo-platform.test', 'SupportPass123!', $totp);
        $this->postJson("/platform/api/v1/approvals/{$approvalUuid}/approve", [
            'expected_hash' => $requestHash,
        ])->assertStatus(409);

        // Tenant admin grants explicit consent
        $tenantLogin = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'admin@zolo.test',
            'password' => 'ZoloPass123!',
        ])->assertOk();
        $tenantToken = (string) $tenantLogin->json('token');

        $this->withToken($tenantToken)
            ->postJson("/api/v1/support-sessions/{$sessionUuid}/consent")
            ->assertOk()
            ->assertJson(['consent_granted' => true]);

        // Mismatched hash is rejected
        $this->signInPlatformWithMfa($op2Id, 'ops2@zolo-platform.test', 'SupportPass123!', $totp);
        $this->postJson("/platform/api/v1/approvals/{$approvalUuid}/approve", [
            'expected_hash' => str_repeat('a', 64),
        ])->assertStatus(409);

        // Requester cannot self-approve
        $this->signInPlatformWithMfa($op1Id, 'ops1@zolo-platform.test', 'SupportPass123!', $totp);
        $lifecycleReq = $this->postJson('/platform/api/v1/tenants/2/lifecycle', [
            'action' => 'security_suspend',
            'reason' => 'Suspected unauthorized credential sharing audit review',
            'idempotency_key' => 'life-susp-2001',
        ])->assertStatus(202);
        $selfApprovalUuid = (string) $lifecycleReq->json('approval_request.request_uuid');

        $this->postJson("/platform/api/v1/approvals/{$selfApprovalUuid}/approve")->assertStatus(403);

        // Independent approver ops2 approves support session once; replay executes idempotently without re-running
        $this->signInPlatformWithMfa($op2Id, 'ops2@zolo-platform.test', 'SupportPass123!', $totp);
        $this->postJson("/platform/api/v1/approvals/{$approvalUuid}/approve", [
            'expected_hash' => $requestHash,
        ])->assertOk()->assertJson(['already_executed' => false]);

        $this->postJson("/platform/api/v1/approvals/{$approvalUuid}/approve", [
            'expected_hash' => $requestHash,
        ])->assertOk()->assertJson(['already_executed' => true]);

        // Support engineer uses approved active session to read metadata
        $this->signInPlatformWithMfa($supportId, 'sup1@zolo-platform.test', 'SupportPass123!', $totp);
        $this->getJson("/platform/api/v1/support-sessions/{$sessionUuid}/tenant-metadata")
            ->assertOk()
            ->assertJsonPath('tenant.id', 1);

        // Tenant revokes session -> immediate 403 block on support engineer
        $this->withToken($tenantToken)
            ->postJson("/api/v1/support-sessions/{$sessionUuid}/revoke")
            ->assertOk();

        $this->signInPlatformWithMfa($supportId, 'sup1@zolo-platform.test', 'SupportPass123!', $totp);
        $this->getJson("/platform/api/v1/support-sessions/{$sessionUuid}/tenant-metadata")->assertStatus(403);

        // Security auditor reads redacted audit export (no secrets/emails leaked)
        $auditorId = $this->createPlatformOperator('auditor@zolo-platform.test', 'Auditor', 'security_auditor', $totp, $rbac);
        $this->signInPlatformWithMfa($auditorId, 'auditor@zolo-platform.test', 'SupportPass123!', $totp);
        $csvRes = $this->get('/platform/api/v1/audit-events/export')->assertOk();
        $this->assertStringContainsString('platform.support_session.metadata_read', (string) $csvRes->getContent());
        $this->assertStringNotContainsString('SupportPass123!', (string) $csvRes->getContent());
    }

    private function createPlatformOperator(
        string $email,
        string $name,
        string $roleSlug,
        PlatformTotpService $totp,
        PlatformRbacService $rbac,
    ): int {
        $id = (int) DB::table('platform_users')->insertGetId([
            'public_id' => (string) Str::uuid(),
            'email' => $email,
            'full_name' => $name,
            'password' => Hash::driver('argon2id')->make('SupportPass123!'),
            'status' => 'active',
            'mfa_enforced' => true,
            'failed_attempts' => 0,
            'session_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rbac->assignRoleBySlug($id, $roleSlug);
        $totp->provisionTotpAndRecoveryCodes($id, $email);

        return $id;
    }

    private function signInPlatformWithMfa(int $userId, string $email, string $password, PlatformTotpService $totp): void
    {
        $server = ['REMOTE_ADDR' => '10.10.0.'.($userId + 10)];
        $this->withServerVariables($server)
            ->postJson('/platform/api/v1/auth/login', [
                'email' => $email,
                'password' => $password,
            ])->assertOk();

        $encrypted = (string) DB::table('platform_mfa_factors')->where('platform_user_id', $userId)->value('secret_encrypted');
        $code = $totp->computeCurrentCode(Crypt::decryptString($encrypted));

        $this->withServerVariables($server)
            ->postJson('/platform/api/v1/auth/mfa/verify', ['code' => $code])
            ->assertOk();
    }
}
