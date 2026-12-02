<?php

namespace App\Domain\Reconciliation\Services;

use App\Domain\Finance\Support\Money;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Compares two MySQL schemas/datasets (source vs target) across all 89 legacy Zolo POS tables
 * verifying row counts, deterministic ordered checksums, orphan foreign-key integrity,
 * and exact bcmath monetary/stock totals.
 */
final class ReconciliationService
{
    /**
     * @var array<int, array{table: string, pk: string, cols: array<int, string>}>
     */
    private const array CHECKSUM_TABLES = [
        ['table' => 'tbl_companies', 'pk' => 'id', 'cols' => ['id', 'business_name', 'currency', 'del_status']],
        ['table' => 'tbl_outlets', 'pk' => 'id', 'cols' => ['id', 'outlet_name', 'company_id', 'del_status']],
        ['table' => 'tbl_users', 'pk' => 'id', 'cols' => ['id', 'full_name', 'email_address', 'role', 'company_id', 'del_status']],
        ['table' => 'tbl_food_menus', 'pk' => 'id', 'cols' => ['id', 'code', 'name', 'sale_price', 'company_id', 'del_status']],
        ['table' => 'tbl_ingredients', 'pk' => 'id', 'cols' => ['id', 'code', 'name', 'purchase_price', 'company_id', 'del_status']],
        ['table' => 'tbl_sales', 'pk' => 'id', 'cols' => ['id', 'sale_no', 'sub_total', 'vat', 'total_payable', 'paid_amount', 'outlet_id', 'company_id', 'del_status']],
        ['table' => 'tbl_sales_details', 'pk' => 'id', 'cols' => ['id', 'sales_id', 'food_menu_id', 'qty', 'menu_unit_price', 'del_status']],
        ['table' => 'tbl_sale_payments', 'pk' => 'id', 'cols' => ['id', 'sale_id', 'payment_id', 'amount', 'outlet_id', 'del_status']],
        ['table' => 'tbl_purchase', 'pk' => 'id', 'cols' => ['id', 'reference_no', 'supplier_id', 'grand_total', 'paid', 'due', 'outlet_id', 'del_status']],
        ['table' => 'tbl_register', 'pk' => 'id', 'cols' => ['id', 'user_id', 'outlet_id', 'company_id', 'opening_balance', 'sale_paid_amount', 'closing_balance', 'register_status']],
    ];

    /**
     * @return array<string, mixed>
     */
    public function reconcile(string $sourceConnection, string $targetConnection): array
    {
        $src = DB::connection($sourceConnection);
        $tgt = DB::connection($targetConnection);

        $srcTables = $this->listLegacyTables($src);
        $tgtTables = $this->listLegacyTables($tgt);

        $missingTables = array_values(array_diff($srcTables, $tgtTables));
        $countMismatches = [];

        foreach ($srcTables as $table) {
            if (in_array($table, $missingTables, true)) {
                continue;
            }
            $srcCount = (int) $src->table($table)->count();
            $tgtCount = (int) $tgt->table($table)->count();
            if ($srcCount !== $tgtCount) {
                $countMismatches[] = [
                    'table' => $table,
                    'source_count' => $srcCount,
                    'target_count' => $tgtCount,
                ];
            }
        }

        $checksumMismatches = [];
        foreach (self::CHECKSUM_TABLES as $spec) {
            $table = $spec['table'];
            if (in_array($table, $missingTables, true) || ! in_array($table, $srcTables, true)) {
                continue;
            }
            $srcHash = $this->tableChecksum($src, $table, $spec['pk'], $spec['cols']);
            $tgtHash = $this->tableChecksum($tgt, $table, $spec['pk'], $spec['cols']);
            if (! hash_equals($srcHash, $tgtHash)) {
                $checksumMismatches[] = [
                    'table' => $table,
                    'source_checksum' => $srcHash,
                    'target_checksum' => $tgtHash,
                ];
            }
        }

        $srcTotals = $this->computeTotals($src);
        $tgtTotals = $this->computeTotals($tgt);
        $totalMismatches = [];
        foreach ($srcTotals as $metric => $srcVal) {
            $tgtVal = $tgtTotals[$metric] ?? '0.0000';
            if (! Money::equals($srcVal, $tgtVal, 4)) {
                $totalMismatches[] = [
                    'metric' => $metric,
                    'source' => $srcVal,
                    'target' => $tgtVal,
                ];
            }
        }

        $orphans = $this->checkOrphans($tgt);
        $orphanTotal = array_sum($orphans);

        $passed = $missingTables === []
            && $countMismatches === []
            && $checksumMismatches === []
            && $totalMismatches === []
            && $orphanTotal === 0;

        return [
            'passed' => $passed,
            'source_database' => (string) $src->getDatabaseName(),
            'target_database' => (string) $tgt->getDatabaseName(),
            'table_count' => count($srcTables),
            'missing_tables' => $missingTables,
            'count_mismatches' => $countMismatches,
            'checksum_mismatches' => $checksumMismatches,
            'total_mismatches' => $totalMismatches,
            'orphans' => $orphans,
            'source_totals' => $srcTotals,
            'target_totals' => $tgtTotals,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function listLegacyTables(ConnectionInterface $conn): array
    {
        $dbName = (string) $conn->getDatabaseName();
        $rows = $conn->select(
            "SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = ? AND (TABLE_NAME LIKE 'tbl\\_%' OR TABLE_NAME LIKE 'oauth\\_%')
             ORDER BY TABLE_NAME",
            [$dbName]
        );

        return array_map(static fn (object $r): string => (string) data_get($r, 'TABLE_NAME'), $rows);
    }

    /**
     * @param  array<int, string>  $cols
     */
    private function tableChecksum(ConnectionInterface $conn, string $table, string $pk, array $cols): string
    {
        $rows = $conn->table($table)->select($cols)->orderBy($pk)->get();
        $ctx = hash_init('sha256');
        foreach ($rows as $row) {
            $normalized = [];
            foreach ($cols as $col) {
                $val = data_get($row, $col);
                $normalized[$col] = is_numeric($val) ? Money::normalize((string) $val, 4) : (string) ($val ?? '');
            }
            hash_update($ctx, json_encode($normalized, JSON_THROW_ON_ERROR)."\n");
        }

        return hash_final($ctx);
    }

    /**
     * @return array<string, string>
     */
    private function computeTotals(ConnectionInterface $conn): array
    {
        return [
            'sales_sub_total' => Money::normalize((string) $conn->table('tbl_sales')->where('del_status', 'Live')->sum('sub_total'), 4),
            'sales_vat' => Money::normalize((string) $conn->table('tbl_sales')->where('del_status', 'Live')->sum('vat'), 4),
            'sales_total_payable' => Money::normalize((string) $conn->table('tbl_sales')->where('del_status', 'Live')->sum('total_payable'), 4),
            'sales_paid_amount' => Money::normalize((string) $conn->table('tbl_sales')->where('del_status', 'Live')->sum('paid_amount'), 4),
            'sales_total_refund' => Money::normalize((string) $conn->table('tbl_sales')->where('del_status', 'Live')->sum('total_refund'), 4),
            'sale_payments_total' => Money::normalize((string) $conn->table('tbl_sale_payments')->where('del_status', 'Live')->sum('amount'), 4),
            'purchases_grand_total' => Money::normalize((string) $conn->table('tbl_purchase')->where('del_status', 'Live')->sum('grand_total'), 4),
            'purchases_paid' => Money::normalize((string) $conn->table('tbl_purchase')->where('del_status', 'Live')->sum('paid'), 4),
            'purchases_due' => Money::normalize((string) $conn->table('tbl_purchase')->where('del_status', 'Live')->sum('due'), 4),
            'register_opening_sum' => Money::normalize((string) $conn->table('tbl_register')->sum('opening_balance'), 4),
            'register_sale_paid_sum' => Money::normalize((string) $conn->table('tbl_register')->sum('sale_paid_amount'), 4),
            'register_closing_sum' => Money::normalize((string) $conn->table('tbl_register')->sum('closing_balance'), 4),
            'purchase_ingredient_qty_sum' => Money::normalize((string) $conn->table('tbl_purchase_ingredients')->where('del_status', 'Live')->sum('quantity_amount'), 4),
            'sale_consumption_qty_sum' => Money::normalize((string) $conn->table('tbl_sale_consumptions_of_menus')->where('del_status', 'Live')->sum('consumption'), 4),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function checkOrphans(ConnectionInterface $conn): array
    {
        return [
            'sales_details_without_sale' => (int) ($conn->selectOne(
                'SELECT COUNT(*) AS cnt FROM tbl_sales_details sd LEFT JOIN tbl_sales s ON s.id = sd.sales_id WHERE s.id IS NULL'
            )->cnt ?? 0),
            'sale_payments_without_sale' => (int) ($conn->selectOne(
                'SELECT COUNT(*) AS cnt FROM tbl_sale_payments sp LEFT JOIN tbl_sales s ON s.id = sp.sale_id WHERE s.id IS NULL'
            )->cnt ?? 0),
            'purchase_ingredients_without_purchase' => (int) ($conn->selectOne(
                'SELECT COUNT(*) AS cnt FROM tbl_purchase_ingredients pi LEFT JOIN tbl_purchase p ON p.id = pi.purchase_id WHERE p.id IS NULL'
            )->cnt ?? 0),
            'menu_ingredients_without_menu' => (int) ($conn->selectOne(
                'SELECT COUNT(*) AS cnt FROM tbl_food_menus_ingredients fmi LEFT JOIN tbl_food_menus fm ON fm.id = fmi.food_menu_id WHERE fm.id IS NULL'
            )->cnt ?? 0),
        ];
    }
}
