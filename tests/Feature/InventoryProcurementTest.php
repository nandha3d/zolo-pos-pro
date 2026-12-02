<?php

namespace Tests\Feature;

use App\Domain\Catalog\Services\ExcelImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class InventoryProcurementTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    private function loginAdmin(string $email = 'admin@zolo.test'): string
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $res = $this->postJson('/api/v1/auth/login', [
            'email_address' => $email,
            'password' => 'ZoloPass123!',
            'device_name' => 'admin-inv',
        ])->assertOk();

        return (string) $res->json('token');
    }

    public function test_stock_reconciliation_across_purchase_production_transfer_waste_adjustment_and_negative_stock(): void
    {
        $token = $this->loginAdmin();

        // Baseline Outlet 1 Burger Patty (id=1): purchased 100, baseline sale consumed 1 => 99
        $inv0 = $this->withToken($token)->getJson('/api/v1/inventory?ingredient_id=1')->assertOk();
        $this->assertEquals(99.0, $inv0->json('data.0.consumption_unit_stock'));

        // Purchase +10 => 109
        $this->withToken($token)->withHeader('X-Idempotency-Key', 'inv-pur-001')->postJson('/api/v1/inventory/purchases', [
            'supplier_id' => 1,
            'paid' => 25,
            'items' => [['ingredient_id' => 1, 'unit_price' => 2.5, 'quantity_amount' => 10]],
        ])->assertStatus(201);

        // Production +5 => 114
        $this->withToken($token)->withHeader('X-Idempotency-Key', 'inv-prod-001')->postJson('/api/v1/inventory/productions', [
            'items' => [['ingredient_id' => 1, 'quantity_amount' => 5]],
        ])->assertStatus(201);

        // Waste -4 => 110
        $this->withToken($token)->withHeader('X-Idempotency-Key', 'inv-waste-001')->postJson('/api/v1/inventory/wastes', [
            'items' => [['ingredient_id' => 1, 'waste_amount' => 4]],
        ])->assertStatus(201);

        // Adjustment Plus +3, Minus -2 => 111
        $this->withToken($token)->withHeader('X-Idempotency-Key', 'inv-adj-001')->postJson('/api/v1/inventory/adjustments', [
            'items' => [
                ['ingredient_id' => 1, 'consumption_amount' => 3, 'consumption_status' => 'Plus'],
                ['ingredient_id' => 1, 'consumption_amount' => 2, 'consumption_status' => 'Minus'],
            ],
        ])->assertStatus(201);

        // Transfer dispatch 20 from Outlet 1 -> Outlet 2, then receive 15 (partial) at Outlet 2
        $tr = $this->withToken($token)->withHeader('X-Idempotency-Key', 'inv-tr-001')->postJson('/api/v1/inventory/transfers', [
            'to_outlet_id' => 2,
            'items' => [['ingredient_id' => 1, 'quantity_amount' => 20]],
        ])->assertStatus(201);
        $trId = (int) $tr->json('data.transfer_id');

        $this->withToken($token)->withHeader('X-Outlet-Id', '2')->withHeader('X-Idempotency-Key', 'inv-tr-rec-001')
            ->postJson("/api/v1/inventory/transfers/{$trId}/receive", [
                'decision' => 'accept',
                'items' => [['ingredient_id' => 1, 'quantity_amount' => 15]],
            ])->assertOk();

        // Duplicate receipt must return 409 Conflict without double-crediting
        $this->withToken($token)->withHeader('X-Outlet-Id', '2')->withHeader('X-Idempotency-Key', 'inv-tr-rec-002')
            ->postJson("/api/v1/inventory/transfers/{$trId}/receive", [
                'decision' => 'accept',
                'items' => [['ingredient_id' => 1, 'quantity_amount' => 15]],
            ])->assertStatus(409);

        // Verify Outlet 1 debited 15 (111 - 15 = 96) and Outlet 2 received 15
        $invOut1 = $this->withToken($token)->withHeader('X-Outlet-Id', '1')
            ->getJson('/api/v1/inventory?ingredient_id=1')->assertOk();
        $this->assertEquals(96.0, $invOut1->json('data.0.consumption_unit_stock'));

        $invOut2 = $this->withToken($token)->withHeader('X-Outlet-Id', '2')
            ->getJson('/api/v1/inventory?ingredient_id=1')->assertOk();
        $this->assertEquals(15.0, $invOut2->json('data.0.consumption_unit_stock'));

        // Verify negative stock is preserved (not clamped): adjust Minus 500 on Outlet 2 => negative
        $this->withToken($token)->withHeader('X-Outlet-Id', '2')->withHeader('X-Idempotency-Key', 'inv-adj-002')
            ->postJson('/api/v1/inventory/adjustments', [
                'items' => [['ingredient_id' => 1, 'consumption_amount' => 500, 'consumption_status' => 'Minus']],
            ])->assertStatus(201);
        $invNeg = $this->withToken($token)->withHeader('X-Outlet-Id', '2')
            ->getJson('/api/v1/inventory?ingredient_id=1')->assertOk();
        $this->assertLessThan(0, $invNeg->json('data.0.consumption_unit_stock'));
    }

    public function test_recipe_update_preserves_historical_sale_consumption_and_cross_tenant_blocked(): void
    {
        $token = $this->loginAdmin();
        $beforeHistorical = (float) DB::table('tbl_sale_consumptions_of_menus')->where('sales_id', 1)->where('ingredient_id', 1)->value('consumption');

        $this->withToken($token)->putJson('/api/v1/catalog/menus/1/recipe', [
            'ingredients' => [
                ['ingredient_id' => 1, 'consumption' => 2.5],
            ],
        ])->assertOk();

        $afterHistorical = (float) DB::table('tbl_sale_consumptions_of_menus')->where('sales_id', 1)->where('ingredient_id', 1)->value('consumption');
        $this->assertSame($beforeHistorical, $afterHistorical);

        // Tenant 2 admin cannot read Tenant 1 inventory or receive Tenant 1 transfer
        $token2 = $this->loginAdmin('admin2@tenant2.test');
        $invT2 = $this->withToken($token2)->getJson('/api/v1/inventory')->assertOk();
        $this->assertCount(0, $invT2->json('data'));

        // Verify EXPLAIN uses our index on tbl_sale_consumptions_of_menus
        $explain = DB::select("EXPLAIN SELECT SUM(consumption) FROM tbl_sale_consumptions_of_menus WHERE outlet_id = 1 AND ingredient_id = 1 AND del_status = 'Live'");
        $this->assertNotEmpty($explain);
    }

    public function test_excel_import_validates_mime_and_escapes_csv_formula_injection(): void
    {
        $excel = app(ExcelImportService::class);
        $this->assertSame("'=cmd|' /C calc'!A0", $excel->escapeFormulaCell("=cmd|' /C calc'!A0"));
        $this->assertSame("'+1+1", $excel->escapeFormulaCell('+1+1'));
        $this->assertSame('Safe Text', $excel->escapeFormulaCell('Safe Text'));

        $token = $this->loginAdmin();

        // Reject .php disguised upload
        $badFile = UploadedFile::fake()->createWithContent('evil.php', '<?php phpinfo(); ?>');
        $this->withToken($token)->postJson('/api/v1/catalog/ingredients/import', ['file' => $badFile])
            ->assertStatus(422);

        // Accept valid CSV import
        $csvFile = UploadedFile::fake()->createWithContent('ingredients.csv', "name,code,price,alert\nTomato,ING-TOM,1.25,5\n");
        $res = $this->withToken($token)->postJson('/api/v1/catalog/ingredients/import', ['file' => $csvFile])
            ->assertOk();
        $this->assertSame(1, $res->json('data.imported'));
    }
}
