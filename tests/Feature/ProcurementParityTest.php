<?php

namespace Tests\Feature;

use App\Domain\Finance\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class ProcurementParityTest extends TestCase
{
    use UsesBaselineDatabase;

    public function test_supplier_and_purchase_workflow_preserves_scope_totals_and_history(): void
    {
        $this->login('admin@zolo.test');
        $supplierFields = ['name' => 'Parity Supplier', 'contact_person' => 'Purchasing Desk', 'phone' => '5550100'];
        $supplier = (int) $this->postJson('/api/v1/finance/suppliers', $supplierFields)->assertCreated()->json('data.supplier_id');
        $this->putJson("/api/v1/finance/suppliers/{$supplier}", array_replace($supplierFields, ['phone' => '5550101']))->assertOk();
        $this->getJson("/api/v1/finance/suppliers/{$supplier}")->assertOk()->assertJsonPath('data.phone', '5550101');

        $params = [
            'supplier_id' => $supplier,
            'date' => '2026-12-02',
            'other' => '0.30',
            'paid' => '10.00',
            'items' => [
                ['ingredient_id' => 1, 'unit_price' => '4.12', 'quantity_amount' => '2.25'],
                ['ingredient_id' => 2, 'unit_price' => '0.43', 'quantity_amount' => '1'],
            ],
        ];
        $key = (string) Str::uuid();
        $endpoint = '/api/v1/inventory/purchases';
        $purchase = (int) $this->postJson($endpoint, $params, ['X-Idempotency-Key' => $key])->assertCreated()->json('data.purchase_id');
        $this->postJson($endpoint, $params, ['X-Idempotency-Key' => $key])->assertCreated()->assertJsonPath('data.purchase_id', $purchase);
        $this->postJson($endpoint, array_replace($params, ['other' => '1.00']), ['X-Idempotency-Key' => $key])->assertConflict();
        $detail = $this->getJson("{$endpoint}/{$purchase}")->assertOk()->assertJsonCount(2, 'items');
        $this->assertEquals(9.70, $detail->json('data.subtotal'));
        $this->assertEquals(10.00, $detail->json('data.grand_total'));
        $this->assertEquals(0, $detail->json('data.due'));
        $line = DB::table('tbl_purchase_ingredients')->where('purchase_id', $purchase)->where('outlet_id', 1)
            ->where('ingredient_id', 1)->first();
        $this->assertNotNull($line);
        $this->assertEquals(2.25, $line->quantity_amount);
        $this->assertSame('9.27', Money::normalize((string) $line->total));
        $this->assertSame(1, DB::table('tbl_audit_logs')->where('event_title', 'Purchase recorded')->where('details', "Purchase ID {$purchase}")->count());
        $this->getJson("{$endpoint}/{$purchase}", ['X-Outlet-Id' => '2'])->assertNotFound();

        $this->deleteJson("/api/v1/finance/suppliers/{$supplier}")->assertNoContent();
        $this->getJson("/api/v1/finance/suppliers/{$supplier}")->assertNotFound();
        $this->getJson("{$endpoint}/{$purchase}")->assertOk()->assertJsonPath('data.supplier_name', 'Parity Supplier');
        $this->getJson('/api/v1/reports/detailed-purchase?date=2026-12-02')->assertOk()
            ->assertJsonPath('data.rows.0.grand_total', '10.00');

        $this->login('admin2@tenant2.test');
        $this->getJson("{$endpoint}/{$purchase}")->assertNotFound();
        $this->putJson('/api/v1/finance/suppliers/1', $supplierFields)->assertNotFound();
        $this->postJson($endpoint, array_replace($params, ['supplier_id' => 1]), ['X-Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
    }

    public function test_procurement_rejects_invalid_input_and_billing_restricted_writes(): void
    {
        $this->login('cashier@zolo.test');
        $this->getJson('/api/v1/finance/suppliers')->assertForbidden();
        $this->getJson('/api/v1/inventory/purchases')->assertForbidden();
        $this->getJson('/api/v1/reports/detailed-purchase')->assertForbidden();

        $this->login('admin@zolo.test');
        $this->postJson('/api/v1/finance/suppliers', ['name' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'contact_person', 'phone']);
        $this->postJson('/api/v1/inventory/purchases', [
            'supplier_id' => 1, 'paid' => '100.00',
            'items' => [['ingredient_id' => 1, 'quantity_amount' => 1, 'unit_price' => '1.00']],
        ], ['X-Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('paid');
        $this->getJson('/api/v1/reports/not-a-report')->assertNotFound();
        $this->getJson('/api/v1/reports/detailed-purchase?start_date=2026-12-03&end_date=2026-12-02')
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');

        DB::table('saas_subscriptions')->where('company_id', 1)->update(['status' => 'restricted', 'restricted_at' => now()]);
        $this->getJson('/api/v1/inventory/purchases')->assertOk();
        $this->getJson('/api/v1/finance/suppliers')->assertOk();
        $this->postJson('/api/v1/finance/suppliers')->assertStatus(402);
        $this->postJson('/api/v1/inventory/purchases', [], ['X-Idempotency-Key' => (string) Str::uuid()])->assertStatus(402);
    }

    private function login(string $email): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $response = $this->postJson('/api/v1/auth/login', [
            'email_address' => $email,
            'password' => 'ZoloPass123!',
            'device_name' => 'procurement-test',
        ])->assertOk();
        $this->withToken((string) $response->json('token'));
    }
}
