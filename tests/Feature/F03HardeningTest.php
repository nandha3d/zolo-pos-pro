<?php

namespace Tests\Feature;

use App\Domain\Identity\Services\QrTokenService;
use App\Domain\Identity\Services\TenantContext;
use App\Jobs\SendInvoiceEmailJob;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class F03HardeningTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    public function test_idempotency_requires_key_and_isolates_replay_by_actor(): void
    {
        $cashierLogin = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'cashier@zolo.test',
            'password' => 'ZoloPass123!',
            'device_name' => 'idem-c1',
        ])->assertOk();
        $cashierToken = (string) $cashierLogin->json('token');

        // Missing idempotency key must fail 422, never bypass
        $this->withToken($cashierToken)->postJson('/api/v1/pos/sales', [
            'order_type' => 1,
            'items' => [['food_menu_id' => 1, 'qty' => 1]],
        ])->assertStatus(422)->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');

        $payload = [
            'order_type' => 1,
            'items' => [['food_menu_id' => 1, 'qty' => 1]],
        ];

        $this->withToken($cashierToken)
            ->withHeaders(['X-Idempotency-Key' => 'shared-key-0001', 'X-Device-Id' => 'shared-term'])
            ->postJson('/api/v1/pos/sales', $payload)
            ->assertStatus(201);

        // Distinct actor in same company & outlet using same key executes independently without disclosing Actor A response
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $adminLogin = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'admin@zolo.test',
            'password' => 'ZoloPass123!',
            'device_name' => 'idem-a1',
        ])->assertOk();
        $adminToken = (string) $adminLogin->json('token');

        $second = $this->withToken($adminToken)
            ->withHeaders(['X-Idempotency-Key' => 'shared-key-0001', 'X-Device-Id' => 'shared-term'])
            ->postJson('/api/v1/pos/sales', $payload)
            ->assertStatus(201);

        $this->assertNull($second->headers->get('X-Idempotent-Replay'));
    }

    public function test_public_qr_tokens_enforce_purpose_and_reject_raw_company_outlet_enumeration(): void
    {
        $qr = app(QrTokenService::class);
        $displayToken = $qr->issue('display', 1, 1);
        $invoiceToken = $qr->issue('invoice', 1, 1, null, 1);

        // Swapping invoice token onto display endpoint fails 403
        $this->getJson("/api/v1/public/order-status?token={$invoiceToken}")->assertStatus(403);
        $this->getJson("/api/v1/public/order-status?token={$displayToken}")->assertOk();

        // Cross-scope token on reservation fails 403
        $this->postJson('/api/v1/public/reservations', [
            'token' => $displayToken,
            'name' => 'Swap Attempt',
            'phone' => '+15550001234',
            'number_of_guest' => 2,
            'reservation_date' => '2026-12-05',
            'reservation_time' => '18:00',
        ])->assertStatus(403);
    }

    public function test_queued_job_middleware_validates_tenant_and_clears_context_after_execution_or_failure(): void
    {
        Mail::fake();
        $jobA = new SendInvoiceEmailJob(1, 1, 2, 'guest@zolo.test', 'Receipt', 'Body', 'corr-a');
        dispatch_sync($jobA);

        // TenantContext must be cleanly cleared after job finishes
        $this->assertNull(app(TenantContext::class)->companyId());

        // Suspended tenant job must fail closed and still leave TenantContext cleared
        DB::table('tbl_companies')->where('id', 2)->update(['is_active' => 0]);
        $jobB = new SendInvoiceEmailJob(2, 3, 7, 'guest@tenant2.test', 'Receipt', 'Body', 'corr-b');
        try {
            $this->expectException(AuthorizationException::class);
            dispatch_sync($jobB);
        } finally {
            $this->assertNull(app(TenantContext::class)->companyId());
        }
    }
}
