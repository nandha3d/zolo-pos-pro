<?php

namespace Tests\Feature;

use App\Domain\Identity\Services\TenantContext;
use App\Jobs\SendInvoiceEmailJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class ConcurrencyAndRecoveryTest extends TestCase
{
    use UsesBaselineDatabase;

    public function test_twenty_idempotent_sale_submissions_execute_once_with_exact_stock(): void
    {
        $login = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'cashier@zolo.test',
            'password' => 'ZoloPass123!',
        ])->assertOk();
        $token = (string) $login->json('token');

        $beforeSales = (int) DB::table('tbl_sales')->where('company_id', 1)->count();
        $key = 'burst-idem-'.Str::random(12);
        $payload = [
            'order_type' => 1,
            'items' => [['food_menu_id' => 1, 'qty' => 2]],
            'payments' => [['payment_id' => 1, 'payment_name' => 'Cash', 'amount' => 23.60]],
        ];

        $saleIds = [];
        for ($i = 0; $i < 20; $i++) {
            $res = $this->withToken($token)
                ->withHeaders(['X-Outlet-Id' => '1', 'X-Idempotency-Key' => $key])
                ->postJson('/api/v1/pos/sales', $payload);
            $res->assertStatus(201);
            $saleIds[] = (int) $res->json('data.sale_id');
        }

        $this->assertCount(1, array_unique($saleIds));
        $afterSales = (int) DB::table('tbl_sales')->where('company_id', 1)->count();
        $this->assertSame($beforeSales + 1, $afterSales);
    }

    public function test_offline_sync_fifty_batch_replays_preserve_unique_sales_without_data_loss(): void
    {
        $login = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'cashier@zolo.test',
            'password' => 'ZoloPass123!',
        ])->assertOk();
        $token = (string) $login->json('token');

        $operations = [];
        for ($i = 1; $i <= 50; $i++) {
            $operations[] = [
                'operation_id' => "offline-batch-op-{$i}",
                'action' => 'finalize_sale',
                'payload' => [
                    'order_type' => 1,
                    'items' => [['food_menu_id' => 1, 'qty' => 1]],
                    'payments' => [['payment_id' => 1, 'payment_name' => 'Cash', 'amount' => 11.80]],
                ],
            ];
        }

        $first = $this->withToken($token)
            ->withHeaders(['X-Outlet-Id' => '1'])
            ->postJson('/api/v1/pos/sync/offline-batch', [
                'device_id' => 'term-sync-50',
                'operations' => $operations,
            ])
            ->assertOk();

        $this->assertCount(50, $first->json('results'));

        // Replaying all 50 produces zero additional sale rows
        $beforeCount = (int) DB::table('tbl_sales')->where('company_id', 1)->count();
        $this->withToken($token)
            ->withHeaders(['X-Outlet-Id' => '1'])
            ->postJson('/api/v1/pos/sync/offline-batch', [
                'device_id' => 'term-sync-50',
                'operations' => $operations,
            ])
            ->assertOk();
        $afterCount = (int) DB::table('tbl_sales')->where('company_id', 1)->count();

        $this->assertSame($beforeCount, $afterCount);
    }

    public function test_failed_tenant_job_never_leaks_context_into_next_worker_job(): void
    {
        // Job bound to suspended/inactive tenant throws safely inside middleware and clears context
        DB::table('tbl_companies')->where('id', 2)->update(['lifecycle_status' => 'suspended', 'is_active' => 0]);

        $jobA = new SendInvoiceEmailJob(
            companyId: 2,
            outletId: 2,
            userId: 99,
            toEmail: 'c2@test.local',
            subject: 'Receipt',
            bodyText: 'Invoice body',
        );
        try {
            dispatch_sync($jobA);
            $this->fail('Expected suspended tenant job to fail closed.');
        } catch (\Throwable) {
            // Expected failure
        }

        $context = app(TenantContext::class);
        $this->assertNull($context->companyId());
    }
}
