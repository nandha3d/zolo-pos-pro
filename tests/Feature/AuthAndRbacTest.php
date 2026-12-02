<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\Company;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\QrTokenService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Settings\Services\TenantSettingsResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class AuthAndRbacTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    public function test_legacy_md5_password_and_plaintext_pin_upgrade_to_argon2id_on_login(): void
    {
        $res = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'legacy.md5@zolo.test',
            'password' => 'LegacyPass1!',
            'device_name' => 'pos-terminal-1',
        ]);

        $res->assertOk()->assertJsonPath('user.email_address', 'legacy.md5@zolo.test');
        $this->assertNotEmpty($res->json('token'));

        /** @var ZoloUser $user */
        $user = app(TenantContext::class)->runInSystemScope(static fn () => ZoloUser::query()->findOrFail(6));
        $this->assertSame('argon2id', $user->password_algo);
        $this->assertTrue(str_starts_with((string) $user->password, '$argon2id$'));
        $this->assertTrue(Hash::driver('argon2id')->check('LegacyPass1!', (string) $user->password));

        $pinRes = $this->postJson('/api/v1/auth/waiter-login-check', [
            'login_pin' => '4321',
            'device_name' => 'waiter-device',
        ]);
        $pinRes->assertOk()->assertJsonPath('user.id', 6);

        $user->refresh();
        $this->assertNull($user->login_pin);
        $this->assertNotNull($user->login_pin_hash);
        $this->assertTrue(Hash::driver('argon2id')->check('4321', (string) $user->login_pin_hash));
    }

    public function test_rate_limit_lockout_and_uniform_non_enumerating_errors(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $r = $this->postJson('/api/v1/auth/login', [
                'email_address' => 'nonexistent@zolo.test',
                'password' => 'WrongPassword1!',
            ]);
            $r->assertStatus(401)->assertJson(['message' => 'Invalid credentials.']);
        }

        $locked = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'nonexistent@zolo.test',
            'password' => 'WrongPassword1!',
        ]);
        $locked->assertStatus(429);
    }

    public function test_web_session_rotation_and_logout_invalidation(): void
    {
        $this->withSession(['pre_login_marker' => 'keep']);
        $oldId = session()->getId();

        $res = $this->post('/Authentication/loginCheck', [
            'email_address' => 'cashier@zolo.test',
            'password' => 'ZoloPass123!',
        ]);
        $res->assertOk();
        $this->assertNotSame($oldId, session()->getId());

        $logout = $this->post('/Authentication/logOut');
        $logout->assertOk();
        $this->assertGuest();
    }

    public function test_two_company_and_outlet_rbac_isolation_matrix(): void
    {
        $cashierLogin = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'cashier@zolo.test',
            'password' => 'ZoloPass123!',
            'device_name' => 'cashier-1',
        ])->assertOk();
        $cashierToken = $cashierLogin->json('token');

        $this->withToken($cashierToken)->getJson('/api/v1/users')->assertStatus(403);
        $this->withToken($cashierToken)->getJson('/api/v1/settings')->assertStatus(403);

        $this->withToken($cashierToken)->withHeader('X-Company-Id', '2')->getJson('/api/v1/auth/me')->assertStatus(403);
        $this->flushHeaders();
        $this->withToken($cashierToken)->postJson('/api/v1/auth/select-outlet', ['outlet_id' => 3])->assertStatus(403);
        $this->withToken($cashierToken)->postJson('/api/v1/auth/select-outlet', ['outlet_id' => 2])->assertStatus(403);

        // Reset in-memory Sanctum guard cache between distinct token identities in the same test method
        $this->app['auth']->forgetGuards();

        $adminLogin = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'admin@zolo.test',
            'password' => 'ZoloPass123!',
            'device_name' => 'admin-1',
        ])->assertOk();
        $adminToken = $adminLogin->json('token');

        $usersRes = $this->withToken($adminToken)->getJson('/api/v1/users')->assertOk();
        $emails = collect($usersRes->json('data'))->pluck('email_address')->all();
        $this->assertContains('cashier@zolo.test', $emails);
        $this->assertNotContains('admin2@tenant2.test', $emails);

        $this->withToken($adminToken)->putJson('/api/v1/users/8', ['full_name' => 'Hacked'])->assertStatus(404);
        $this->withToken($adminToken)->deleteJson('/api/v1/outlets/3')->assertStatus(404);

        $settingsRes = $this->withToken($adminToken)->getJson('/api/v1/settings')->assertOk();
        $this->assertArrayNotHasKey('payment_settings', $settingsRes->json('data'));
        $this->assertArrayNotHasKey('smtp_details', $settingsRes->json('data'));

        // Legacy Super Admin string accounts are quarantined and cannot sign in or bypass tenant isolation
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->postJson('/api/v1/auth/login', [
            'email_address' => 'superadmin@zolo.test',
            'password' => 'ZoloPass123!',
            'device_name' => 'sa-1',
        ])->assertStatus(403);
    }

    public function test_encrypted_secret_roundtrip_and_qr_token_scoping(): void
    {
        $resolver = app(TenantSettingsResolver::class);
        $company = Company::query()->findOrFail(1);
        $decrypted = $resolver->decryptSecretPayload($company->payment_settings);
        $this->assertSame('sandbox', $decrypted['field_2_v'] ?? null);

        $qr = app(QrTokenService::class);
        $token = $qr->issue('self_order', 1, 1, 1, null, 30);
        $resolved = $qr->resolve($token, 'self_order');
        $this->assertNotNull($resolved);
        $this->assertSame(1, (int) data_get($resolved, 'company_id'));
        $this->assertNull($qr->resolve($token, 'invoice'));
        $qr->revoke($token);
        $this->assertNull($qr->resolve($token, 'self_order'));
    }

    public function test_legacy_singup_alias_registers_tenant_with_argon2id(): void
    {
        $res = $this->postJson('/singup', [
            'business_name' => 'New Cafe',
            'full_name' => 'Owner Cafe',
            'email_address' => 'owner@newcafe.test',
            'phone' => '+15559990000',
            'password' => 'StrongPass123!',
            'plan_id' => 1,
        ]);

        $res->assertStatus(201);
        $userId = (int) $res->json('data.user_id');
        $created = DB::table('tbl_users')->where('id', $userId)->first();
        $this->assertSame('argon2id', $created->password_algo);
        $this->assertTrue(str_starts_with((string) $created->password, '$argon2id$'));
    }
}
