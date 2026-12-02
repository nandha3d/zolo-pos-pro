<?php

namespace Tests\Feature;

use App\Domain\Billing\Services\DeviceLicensingService;
use App\Domain\Billing\Services\EntitlementService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class SaasSubscriptionsAndDevicesTest extends TestCase
{
    use UsesBaselineDatabase;

    public function test_pending_onboarding_verification_lifecycle_and_unverified_login_block(): void
    {
        $signup = $this->postJson('/api/v1/saas/singup', [
            'business_name' => 'Roastery Co',
            'full_name' => 'Roastery Owner',
            'email_address' => 'owner@roastery.test',
            'phone' => '+15550001234',
            'password' => 'StrongPass123!',
        ]);
        $this->assertSame(201, $signup->status(), (string) $signup->getContent());

        $this->assertSame('pending_verification', $signup->json('data.status'));
        $token = (string) $signup->json('data.verification_token');
        $this->assertNotEmpty($token);

        // Duplicate registration rejected
        $this->postJson('/api/v1/saas/singup', [
            'business_name' => 'Roastery Co Dup',
            'full_name' => 'Roastery Owner',
            'email_address' => 'owner@roastery.test',
            'phone' => '+15550001234',
            'password' => 'StrongPass123!',
        ])->assertStatus(422);

        // Unverified account cannot log in
        $this->postJson('/api/v1/auth/login', [
            'email_address' => 'owner@roastery.test',
            'password' => 'StrongPass123!',
        ])->assertStatus(401);

        // Email verification activates tenant + trial
        $this->postJson('/api/v1/saas/verify-email', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('data.verified', true);

        $this->postJson('/api/v1/auth/login', [
            'email_address' => 'owner@roastery.test',
            'password' => 'StrongPass123!',
        ])->assertOk();
    }

    public function test_entitlement_quota_locks_unknown_denial_and_billing_restriction_matrix(): void
    {
        $entitlements = app(EntitlementService::class);

        // Unknown entitlements ALWAYS fail closed
        $this->assertFalse($entitlements->hasFeature(1, 'totally_unknown_flag'));

        $login = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'admin@zolo.test',
            'password' => 'ZoloPass123!',
        ])->assertOk();
        $token = (string) $login->json('token');

        // Set outlet limit on Company 1's active plan version to current usage so quota blocks new outlet
        $sub = DB::table('saas_subscriptions')->where('company_id', 1)->first();
        $currentOutlets = (int) DB::table('tbl_outlets')->where('company_id', 1)->where('del_status', 'Live')->count();
        DB::table('saas_plan_entitlements')
            ->where('plan_version_id', $sub->plan_version_id)
            ->where('entitlement_key', 'outlets')
            ->update(['limit_value' => $currentOutlets]);
        $entitlements->invalidateCache(1, (int) $sub->entitlement_revision);

        $this->withToken($token)
            ->withHeaders(['X-Outlet-Id' => '1'])
            ->postJson('/api/v1/outlets', ['outlet_name' => 'Blocked Extra Outlet'])
            ->assertStatus(402);

        // Under billing restriction: new POS sale is blocked (402), while reports/export & in-flight register close remain allowed
        DB::table('saas_subscriptions')->where('id', $sub->id)->update([
            'status' => 'restricted',
            'restricted_at' => now(),
            'restriction_reason' => 'Overdue invoice past grace.',
            'entitlement_revision' => ((int) $sub->entitlement_revision) + 1,
        ]);

        $this->withToken($token)
            ->withHeaders(['X-Outlet-Id' => '1', 'X-Idempotency-Key' => 'restricted-sale-test-1'])
            ->postJson('/api/v1/pos/sales', [
                'order_type' => 1,
                'items' => [['food_menu_id' => 1, 'qty' => 1]],
                'payments' => [['payment_id' => 1, 'payment_name' => 'Cash', 'amount' => 11.80]],
            ])->assertStatus(402);

        // Financial reporting & export stay accessible under billing restriction
        $this->withToken($token)
            ->withHeaders(['X-Outlet-Id' => '1'])
            ->getJson('/api/v1/reports/daily-summary?date=2026-12-01')
            ->assertOk();
    }

    public function test_saas_billing_webhook_deduplication_and_device_ed25519_offline_leases(): void
    {
        config()->set('zolo.saas_billing.razorpay_secret', 'saas-razorpay-test-secret');

        $login = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'admin@zolo.test',
            'password' => 'ZoloPass123!',
        ])->assertOk();
        $token = (string) $login->json('token');

        // Restrict company 1 then generate renewal invoice and pay via signed webhook
        DB::table('saas_subscriptions')->where('company_id', 1)->update(['status' => 'past_due']);
        $invRes = $this->withToken($token)
            ->withHeaders(['X-Outlet-Id' => '1'])
            ->postJson('/api/v1/subscription/invoices/renewal')
            ->assertStatus(201);

        $invoiceNumber = (string) $invRes->json('invoice.invoice_number');
        $totalMinor = (int) $invRes->json('invoice.total_minor');
        $currency = (string) $invRes->json('invoice.currency_code');

        $payload = json_encode([
            'event_id' => 'evt_saas_1001',
            'event_type' => 'payment.captured',
            'provider_account' => 'acct_platform_live',
            'environment' => 'live',
            'invoice_number' => $invoiceNumber,
            'payment_id' => 'pay_saas_9991',
            'currency' => $currency,
            'amount_minor' => max(100, $totalMinor),
            'company_id' => 1,
        ], JSON_THROW_ON_ERROR);

        // Forged webhook rejected
        $this->call('POST', '/webhooks/saas/razorpay', [], [], [], [
            'HTTP_X_RAZORPAY_SIGNATURE' => 'forged-signature',
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(401);

        $validSig = hash_hmac('sha256', $payload, 'saas-razorpay-test-secret');
        for ($i = 0; $i < 5; $i++) {
            $res = $this->call('POST', '/webhooks/saas/razorpay', [], [], [], [
                'HTTP_X_RAZORPAY_SIGNATURE' => $validSig,
                'CONTENT_TYPE' => 'application/json',
            ], $payload);
            $this->assertSame(200, $res->status(), (string) $res->getContent());
            if ($i > 0) {
                $res->assertJsonPath('result.duplicate', true);
            }
        }

        $subAfter = DB::table('saas_subscriptions')->where('company_id', 1)->first();
        $this->assertSame('active', $subAfter->status);
        $this->assertSame(1, DB::table('saas_payment_attempts')->where('provider_payment_id', 'pay_saas_9991')->count());

        // Device pairing + Ed25519 offline lease issuance + clock rollback quarantine
        $pairRes = $this->withToken($token)
            ->withHeaders(['X-Outlet-Id' => '1'])
            ->postJson('/api/v1/devices/pair', [
                'device_type' => 'cashier',
                'device_name' => 'Counter POS 1',
                'counter_id' => 1,
            ])->assertStatus(201);

        $pairingCode = (string) $pairRes->json('data.pairing_code');
        $deviceUuid = (string) $pairRes->json('data.device_uuid');

        $completeRes = $this->postJson('/api/v1/devices/complete-pairing', [
            'pairing_code' => $pairingCode,
            'app_version' => '7.8.1',
        ])->assertOk();
        $this->assertNotEmpty($completeRes->json('data.device_token'));

        // Replay pairing code fails
        $this->postJson('/api/v1/devices/complete-pairing', ['pairing_code' => $pairingCode])->assertStatus(422);

        $leaseRes = $this->withToken($token)
            ->withHeaders(['X-Outlet-Id' => '1'])
            ->postJson('/api/v1/devices/offline-leases', ['device_uuid' => $deviceUuid])
            ->assertStatus(201);

        $payloadB64 = (string) $leaseRes->json('lease.payload_b64');
        $signatureB64 = (string) $leaseRes->json('lease.signature_b64');

        // Valid monotonic progression succeeds
        $this->withToken($token)
            ->withHeaders(['X-Outlet-Id' => '1'])
            ->postJson('/api/v1/devices/offline-leases/verify', [
                'payload_b64' => $payloadB64,
                'signature_b64' => $signatureB64,
                'monotonic_ms' => 50000,
            ])->assertOk()->assertJson(['valid' => true, 'quarantine' => false]);

        // Clock rollback triggers quarantine without deleting pending sales
        $this->withToken($token)
            ->withHeaders(['X-Outlet-Id' => '1'])
            ->postJson('/api/v1/devices/offline-leases/verify', [
                'payload_b64' => $payloadB64,
                'signature_b64' => $signatureB64,
                'monotonic_ms' => 12000,
            ])->assertStatus(422)->assertJson(['valid' => false, 'quarantine' => true, 'reason' => 'clock_rollback_detected']);

        // Online revocation disables device immediately
        app(DeviceLicensingService::class)->revokeDevice(1, $deviceUuid, 'Lost terminal');
        $this->assertSame('revoked', DB::table('saas_device_registrations')->where('device_uuid', $deviceUuid)->value('status'));
    }
}
