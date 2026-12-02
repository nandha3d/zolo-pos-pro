<?php

namespace Tests\Feature;

use App\Domain\Identity\Services\QrTokenService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class KitchenWaiterSyncTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    public function test_kitchen_station_routing_cooking_notification_and_authenticated_waiter_api(): void
    {
        // Unauthenticated IR_api call must be rejected 401
        $this->postJson('/api/v1/ir-api/get_notifications')->assertStatus(401);

        $adminLogin = $this->postJson('/api/v1/auth/login', [
            'email_address' => 'admin@zolo.test',
            'password' => 'ZoloPass123!',
            'device_name' => 'admin-kds',
        ])->assertOk();
        $adminToken = (string) $adminLogin->json('token');

        // Place running order containing Burger (cat 1 -> Hot Kitchen id=1) and Cola (cat 2 -> Bar Station id=2)
        $orderRes = $this->withToken($adminToken)->withHeader('X-Idempotency-Key', 'kds-ro-001')->postJson('/api/v1/pos/running-orders', [
            'order_type' => 1,
            'table_id' => 1,
            'waiter_id' => 5,
            'items' => [
                ['food_menu_id' => 1, 'qty' => 1],
                ['food_menu_id' => 2, 'qty' => 1],
            ],
        ])->assertStatus(201);
        $kitchenSaleId = (int) $orderRes->json('data.kitchen_sale_id');

        // Kitchen 1 (Hot Kitchen) sees only Classic Burger; Kitchen 2 (Bar) sees only Iced Cola
        $hot = $this->withToken($adminToken)->getJson('/api/v1/kitchen/orders?kitchen_id=1')->assertOk();
        $hotItems = collect($hot->json('data'))->firstWhere('order.id', $kitchenSaleId)['items'];
        $this->assertCount(1, $hotItems);
        $this->assertSame('Classic Burger', $hotItems[0]['menu_name']);

        $bar = $this->withToken($adminToken)->getJson('/api/v1/kitchen/orders?kitchen_id=2')->assertOk();
        $barItems = collect($bar->json('data'))->firstWhere('order.id', $kitchenSaleId)['items'];
        $this->assertCount(1, $barItems);
        $this->assertSame('Iced Cola', $barItems[0]['menu_name']);

        // Mark burger Done -> creates notification for Waiter (id=5)
        $detailId = (int) $hotItems[0]['id'];
        $this->withToken($adminToken)->postJson("/api/v1/kitchen/items/{$detailId}/status", [
            'cooking_status' => 'Done',
        ])->assertOk()->assertJsonPath('data.cooking_status', 'Done');

        $this->app['auth']->forgetGuards();
        $waiterLogin = $this->postJson('/api/v1/ir-api/waiter_login_pin_check', [
            'login_pin' => '5678',
            'device_name' => 'waiter-app',
        ])->assertOk();
        $waiterToken = (string) $waiterLogin->json('token');

        $notifs = $this->withToken($waiterToken)->postJson('/api/v1/ir-api/get_notifications')->assertOk();
        $this->assertNotEmpty($notifs->json());
    }

    public function test_public_qr_self_order_invoice_and_customer_display_redaction(): void
    {
        $qr = app(QrTokenService::class);
        $selfToken = $qr->issue('self_order', 1, 1, 1);
        $invToken = $qr->issue('invoice', 1, 1, null, 1);
        $displayToken = $qr->issue('display', 1, 1);
        $reservationToken = $qr->issue('reservation', 1, 1);

        $this->getJson("/api/v1/public/self-order/{$selfToken}")
            ->assertOk()
            ->assertJsonPath('table_id', 1);

        $this->withHeader('X-Idempotency-Key', 'self-order-op-001')->postJson("/api/v1/public/self-order/{$selfToken}", [
            'items' => [['food_menu_id' => 1, 'qty' => 1]],
        ])->assertStatus(201);

        $this->getJson("/api/v1/public/invoice/{$invToken}")
            ->assertOk()
            ->assertJsonPath('data.sale.sale_no', '000001');

        // Order status screen requires display token and exposes only safe display fields
        $this->getJson('/api/v1/public/order-status?company_id=1&outlet_id=1')->assertStatus(422);
        $status = $this->getJson("/api/v1/public/order-status?token={$displayToken}")->assertOk();
        $first = $status->json('data.0');
        $this->assertArrayNotHasKey('customer_id', $first);
        $this->assertArrayNotHasKey('paid_amount', $first);

        // Reservation creation requires purpose-bound reservation token
        $this->postJson('/api/v1/public/reservations', [
            'token' => $reservationToken,
            'name' => 'Guest Table',
            'phone' => '+15550109999',
            'number_of_guest' => 4,
            'reservation_date' => '2026-12-05',
            'reservation_time' => '19:30',
        ])->assertStatus(201);
        $this->assertGreaterThan(0, DB::table('tbl_reservations')->count());
    }
}
