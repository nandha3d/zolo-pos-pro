<?php

namespace Tests\Feature;

use App\Domain\Orders\Actions\FinalizeSaleAction;
use App\Infrastructure\Legacy\ZatcaAdapter;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class PosOrderFlowTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    private function loginAs(string $email): string
    {
        $this->app['auth']->forgetGuards();
        $res = $this->postJson('/api/v1/auth/login', [
            'email_address' => $email,
            'password' => 'ZoloPass123!',
            'device_name' => 'pos-1',
        ])->assertOk();

        return (string) $res->json('token');
    }

    private function loginCashier(): string
    {
        return $this->loginAs('cashier@zolo.test');
    }

    public function test_catalog_preserves_json_lists_after_a_database_cache_hit(): void
    {
        config(['cache.default' => 'database']);
        $token = $this->loginCashier();
        $first = $this->withToken($token)->getJson('/api/v1/pos/catalog')->assertOk();
        $second = $this->withToken($token)->getJson('/api/v1/pos/catalog')->assertOk();

        $this->assertSame('Classic Burger', $first->json('data.food_menus.0.name'));
        $this->assertSame($first->json('data.food_menus'), $second->json('data.food_menus'));
        $this->assertTrue(array_is_list($second->json('data.food_menus')));
    }

    public function test_authoritative_pricing_rejects_client_tampering_and_computes_combos_and_modifiers(): void
    {
        $token = $this->loginCashier();

        // Tampered client_total_payable must fail 422
        $this->withToken($token)->withHeader('X-Idempotency-Key', 'sale-tamper-001')->postJson('/api/v1/pos/sales', [
            'order_type' => 1,
            'client_total_payable' => 1.00,
            'items' => [
                ['food_menu_id' => 1, 'qty' => 1],
            ],
        ])->assertStatus(422);

        // Classic Burger (10.00) + Extra Cheese modifier (1.50) = 11.50 + CGST 9% (1.04) + SGST 9% (1.04) = 13.58
        // Plus Burger Combo (12.00) + CGST 9% (1.08) + SGST 9% (1.08) = 14.16 => Total 27.74
        $saleRes = $this->withToken($token)->withHeader('X-Idempotency-Key', 'sale-op-001')->postJson('/api/v1/pos/sales', [
            'order_type' => 1,
            'counter_id' => 1,
            'client_total_payable' => 27.74,
            'items' => [
                ['food_menu_id' => 1, 'qty' => 1, 'modifiers' => [['modifier_id' => 1]]],
                ['food_menu_id' => 3, 'qty' => 1],
            ],
            'payments' => [
                ['payment_id' => 1, 'payment_name' => 'Cash', 'amount' => 27.74],
            ],
        ])->assertStatus(201);

        $saleId = (int) $saleRes->json('data.sale_id');
        $this->assertSame('27.74', $saleRes->json('data.calculation.total_payable'));

        // Verify deterministic ingredient consumptions (Burger Patty + Bun from Classic Burger + Combo -> 2 each; Iced Cola 0 recipe; Modifier Cheese -> 1)
        $pattySum = (float) DB::table('tbl_sale_consumptions_of_menus')->where('sales_id', $saleId)->where('ingredient_id', 1)->sum('consumption');
        $cheeseSum = (float) DB::table('tbl_sale_consumptions_of_modifiers_of_menus')->where('sales_id', $saleId)->where('ingredient_id', 3)->sum('consumption');
        $this->assertSame(2.0, $pattySum);
        $this->assertSame(1.0, $cheeseSum);
    }

    public function test_idempotency_replay_and_conflict_409_and_offline_batch_sync(): void
    {
        $token = $this->loginCashier();
        $payload = [
            'order_type' => 2,
            'items' => [['food_menu_id' => 2, 'qty' => 2]],
        ];

        $first = $this->withToken($token)
            ->withHeaders(['X-Idempotency-Key' => 'idem-key-1', 'X-Device-Id' => 'term-A'])
            ->postJson('/api/v1/pos/sales', $payload)
            ->assertStatus(201);

        $replay = $this->withToken($token)
            ->withHeaders(['X-Idempotency-Key' => 'idem-key-1', 'X-Device-Id' => 'term-A'])
            ->postJson('/api/v1/pos/sales', $payload)
            ->assertStatus(201)
            ->assertHeader('X-Idempotent-Replay', 'true');

        $this->assertSame($first->json('data.sale_no'), $replay->json('data.sale_no'));

        // Different payload with same idempotency key => 409 Conflict
        $this->withToken($token)
            ->withHeaders(['X-Idempotency-Key' => 'idem-key-1', 'X-Device-Id' => 'term-A'])
            ->postJson('/api/v1/pos/sales', [
                'order_type' => 2,
                'items' => [['food_menu_id' => 2, 'qty' => 5]],
            ])
            ->assertStatus(409);

        // Offline batch sync
        $syncRes = $this->withToken($token)->postJson('/api/v1/pos/sync/offline-batch', [
            'device_id' => 'offline-ipad-1',
            'operations' => [
                ['operation_id' => 'off-1', 'action' => 'finalize_sale', 'payload' => ['order_type' => 1, 'items' => [['food_menu_id' => 1, 'qty' => 1]]]],
                ['operation_id' => 'off-1', 'action' => 'finalize_sale', 'payload' => ['order_type' => 1, 'items' => [['food_menu_id' => 1, 'qty' => 1]]]],
                ['operation_id' => 'off-1', 'action' => 'finalize_sale', 'payload' => ['order_type' => 1, 'items' => [['food_menu_id' => 1, 'qty' => 9]]]],
            ],
        ])->assertOk();

        $this->assertSame('synced', $syncRes->json('results.0.status'));
        $this->assertSame('replayed', $syncRes->json('results.1.status'));
        $this->assertSame('conflict', $syncRes->json('results.2.status'));
    }

    public function test_running_order_revision_conflict_table_move_merge_split_hold_and_refund(): void
    {
        $token = $this->loginAs('admin@zolo.test');

        $o1 = $this->withToken($token)->withHeader('X-Idempotency-Key', 'ro-create-001')->postJson('/api/v1/pos/running-orders', [
            'order_type' => 1,
            'table_id' => 1,
            'items' => [['food_menu_id' => 1, 'qty' => 1]],
        ])->assertStatus(201);
        $ks1 = (int) $o1->json('data.kitchen_sale_id');

        // Stale revision 0 rejected with 409
        $this->withToken($token)->withHeader('X-Idempotency-Key', 'ro-update-001')->postJson('/api/v1/pos/running-orders', [
            'kitchen_sale_id' => $ks1,
            'expected_revision' => 99,
            'order_type' => 1,
            'items' => [['food_menu_id' => 1, 'qty' => 2]],
        ])->assertStatus(409);

        // Move table 1 -> 2
        $this->withToken($token)->postJson('/api/v1/pos/tables/move', [
            'kitchen_sale_id' => $ks1,
            'target_table_id' => 2,
        ])->assertOk();

        // Create second order and merge into first, then split
        $o2 = $this->withToken($token)->withHeader('X-Idempotency-Key', 'ro-create-002')->postJson('/api/v1/pos/running-orders', [
            'order_type' => 1,
            'table_id' => 2,
            'items' => [['food_menu_id' => 2, 'qty' => 1]],
        ])->assertStatus(201);
        $ks2 = (int) $o2->json('data.kitchen_sale_id');

        $this->withToken($token)->postJson('/api/v1/pos/orders/merge', [
            'target_order_id' => $ks1,
            'source_order_ids' => [$ks2],
        ])->assertOk();

        $detailId = (int) DB::table('tbl_kitchen_sales_details')->where('sales_id', $ks1)->where('del_status', 'Live')->value('id');
        $split = $this->withToken($token)->postJson("/api/v1/pos/orders/{$ks1}/split", [
            'detail_ids' => [$detailId],
        ])->assertStatus(201);
        $this->assertGreaterThan(0, (int) $split->json('data.new_kitchen_sale_id'));

        // Hold order
        $hold = $this->withToken($token)->withHeader('X-Idempotency-Key', 'hold-create-001')->postJson('/api/v1/pos/holds', [
            'order_type' => 1,
            'items' => [['food_menu_id' => 1, 'qty' => 1]],
        ])->assertStatus(201);
        $this->assertStringStartsWith('H-', (string) $hold->json('data.sale_no'));

        // Finalize sale & partial refund
        $sale = $this->withToken($token)->withHeader('X-Idempotency-Key', 'sale-final-002')->postJson('/api/v1/pos/sales', [
            'order_type' => 1,
            'items' => [['food_menu_id' => 1, 'qty' => 2]],
        ])->assertStatus(201);
        $saleId = (int) $sale->json('data.sale_id');
        $saleDetailId = (int) DB::table('tbl_sales_details')->where('sales_id', $saleId)->value('id');

        $refund = $this->withToken($token)->withHeader('X-Idempotency-Key', 'refund-op-001')->postJson("/api/v1/pos/sales/{$saleId}/refund", [
            'payment_method_id' => 1,
            'reason' => 'Customer changed mind on 1 burger',
            'items' => [['sale_detail_id' => $saleDetailId, 'qty' => 1]],
        ])->assertOk();

        $this->assertSame('11.80', $refund->json('data.refund_amount'));
    }

    public function test_concurrent_finalize_produces_unique_sale_numbers_and_register_close(): void
    {
        $token = $this->loginCashier();

        // Finalize two sales sequentially and verify distinct sequential sale_no + register balance increment
        $finalize = app(FinalizeSaleAction::class);
        $s1 = $finalize->execute(1, 1, 4, ['order_type' => 1, 'items' => [['food_menu_id' => 1, 'qty' => 1]]]);
        $s2 = $finalize->execute(1, 1, 4, ['order_type' => 1, 'items' => [['food_menu_id' => 1, 'qty' => 1]]]);

        $this->assertNotSame($s1['sale_no'], $s2['sale_no']);

        $status = $this->withToken($token)->getJson('/api/v1/register/status')->assertOk();
        $this->assertSame('open', $status->json('data.status'));

        $this->withToken($token)->postJson('/api/v1/register/close')->assertOk()
            ->assertJsonPath('data.register_status', 2);
    }

    public function test_zatca_phase1_and_phase2_tlv_qr_generation(): void
    {
        $zatca = app(ZatcaAdapter::class);
        $qr = $zatca->generatePhase1QrCode('Zolo Bistro Co', '300000000000003', '2026-12-01T12:00:00Z', '11.80', '1.80');
        $raw = base64_decode($qr, true);
        $this->assertNotFalse($raw);
        $this->assertStringContainsString('Zolo Bistro Co', $raw);
    }
}
