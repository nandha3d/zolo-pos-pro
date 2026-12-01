<?php

namespace Tests\Feature;

use App\Domain\Inventory\Services\InventoryStockService;
use App\Domain\Messaging\Services\MessagingService;
use App\Jobs\SendSmsNotificationJob;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class ReconciliationAndConcurrencyTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    public function test_reconciliation_passes_for_identical_db_and_flags_mismatches(): void
    {
        // Same connection self-reconciliation passes with exit 0 across 89 tables
        $this->assertSame(0, Artisan::call('zolo:reconcile', ['--source' => 'mysql', '--target' => 'mysql', '--json' => true]));
        $report = json_decode(Artisan::output(), true);
        $this->assertTrue($report['passed']);
        $this->assertSame(89, $report['table_count']);
        $this->assertSame(0, array_sum($report['orphans']));

        // Create temporary cloned database, mutate 1 payment amount, verify mismatch exit 1
        $tempDb = 'zolo_pos_recon_diff';
        $cfg = config('database.connections.mysql');
        $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', (string) $cfg['host'], (string) $cfg['port']);
        $pdo = new \PDO($dsn, (string) $cfg['username'], (string) $cfg['password'], [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        ]);

        $pdo->exec("DROP DATABASE IF EXISTS `{$tempDb}`");
        $pdo->exec("CREATE DATABASE `{$tempDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        try {
            $targetDb = (string) $cfg['database'];
            $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$targetDb}' AND (TABLE_NAME LIKE 'tbl\\_%' OR TABLE_NAME LIKE 'oauth\\_%')")->fetchAll(\PDO::FETCH_COLUMN);

            $pdo->exec("USE `{$tempDb}`");
            foreach ($tables as $tbl) {
                $pdo->exec("CREATE TABLE `{$tbl}` LIKE `{$targetDb}`.`{$tbl}`");
                $pdo->exec("INSERT INTO `{$tbl}` SELECT * FROM `{$targetDb}`.`{$tbl}`");
            }

            // Force intentional 1-row divergence on cloned DB
            $pdo->exec("UPDATE `{$tempDb}`.`tbl_sales` SET `total_payable` = `total_payable` + 5.00 WHERE `id` = 1");

            config(['database.connections.recon_diff' => array_merge($cfg, ['database' => $tempDb])]);

            $this->assertSame(1, Artisan::call('zolo:reconcile', ['--source' => 'mysql', '--target' => 'recon_diff', '--json' => true]));
            $diffReport = json_decode(Artisan::output(), true);
            $this->assertFalse($diffReport['passed']);
            $this->assertNotEmpty($diffReport['checksum_mismatches']);
            $this->assertNotEmpty($diffReport['total_mismatches']);
        } finally {
            DB::purge('recon_diff');
            $pdo->exec("DROP DATABASE IF EXISTS `{$tempDb}`");
        }
    }

    public function test_failure_injected_transaction_rollback_and_dead_letter_audit(): void
    {
        /** @var InventoryStockService $stock */
        $stock = app(InventoryStockService::class);
        $beforeStock = $stock->getStockReport(1, 1, 1)[0]['consumption_unit_stock'];
        $beforePurchases = DB::table('tbl_purchase')->count();

        // Inject invalid non-existent ingredient inside purchase items -> full rollback expected
        $threw = false;
        try {
            $stock->createPurchase(1, 1, 2, [
                'supplier_id' => 1,
                'paid' => 10,
                'items' => [
                    ['ingredient_id' => 1, 'unit_price' => 2.50, 'quantity_amount' => 4],
                    ['ingredient_id' => 999999, 'unit_price' => 1.00, 'quantity_amount' => 1],
                ],
            ]);
        } catch (\Throwable) {
            $threw = true;
        }

        $this->assertTrue($threw);
        $this->assertSame($beforePurchases, DB::table('tbl_purchase')->count());
        $this->assertEquals($beforeStock, $stock->getStockReport(1, 1, 1)[0]['consumption_unit_stock']);

        // Queued job retry & dead-letter visibility after failure
        DB::table('tbl_companies')->where('id', 1)->update([
            'sms_service_provider' => 2,
            'sms_details' => json_encode(['provider' => 'twilio', 'account_sid' => 'AC1', 'auth_token' => 'T1', 'from' => '+1555'], JSON_THROW_ON_ERROR),
        ]);
        Http::fake(['api.twilio.com/*' => Http::response(['error' => 'down'], 503)]);

        $jobFailed = false;
        try {
            (new SendSmsNotificationJob(1, 1, 2, '+15551112222', 'retry check'))->handle(app(MessagingService::class));
        } catch (\Throwable) {
            $jobFailed = true;
        }
        $this->assertTrue($jobFailed);

        DB::table('failed_jobs')->insert([
            'uuid' => 'dead-letter-test-uuid-1',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => SendSmsNotificationJob::class], JSON_THROW_ON_ERROR),
            'exception' => 'RuntimeException: Simulated 503 SMS provider outage',
            'failed_at' => now(),
        ]);

        $this->assertSame(0, Artisan::call('zolo:queue:audit-failed', ['--json' => true]));
        $audit = json_decode(Artisan::output(), true);
        $this->assertGreaterThanOrEqual(1, $audit['count']);
    }
}
