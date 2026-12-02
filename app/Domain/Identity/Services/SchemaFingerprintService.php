<?php

namespace App\Domain\Identity\Services;

use Illuminate\Support\Facades\DB;

/**
 * Computes deterministic schema fingerprints and MySQL 8.4 compatibility diagnostics.
 */
final class SchemaFingerprintService
{
    /** @var array<int, string> */
    private const array REQUIRED_V78_TABLES = [
        'tbl_access',
        'tbl_companies',
        'tbl_customers',
        'tbl_food_menus',
        'tbl_ingredients',
        'tbl_kitchen_sales',
        'tbl_outlets',
        'tbl_register',
        'tbl_roles',
        'tbl_role_access',
        'tbl_sales',
        'tbl_sales_details',
        'tbl_sale_consumptions',
        'tbl_sale_payments',
        'tbl_settings',
        'tbl_users',
    ];

    /**
     * @return array{
     *     database: string,
     *     mysql_version: string,
     *     sql_mode: string,
     *     table_count: int,
     *     missing_required_tables: array<int, string>,
     *     fingerprint: string,
     *     zero_date_defaults: array<int, string>
     * }
     */
    public function inspect(?string $connection = null): array
    {
        $conn = DB::connection($connection);
        $dbName = (string) $conn->getDatabaseName();
        $versionRow = $conn->selectOne('SELECT VERSION() AS ver, @@sql_mode AS sql_mode');
        $mysqlVersion = (string) data_get($versionRow, 'ver', 'unknown');
        $sqlMode = (string) data_get($versionRow, 'sql_mode', '');

        $tables = $conn->select(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'tbl_%' ORDER BY TABLE_NAME",
            [$dbName]
        );
        $tableNames = array_map(static fn (object $row): string => (string) data_get($row, 'TABLE_NAME'), $tables);

        $missing = array_values(array_diff(self::REQUIRED_V78_TABLES, $tableNames));

        $columns = $conn->select(
            "SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_DEFAULT
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'tbl_%'
             ORDER BY TABLE_NAME, ORDINAL_POSITION",
            [$dbName]
        );

        $sigParts = [];
        $zeroDates = [];
        foreach ($columns as $col) {
            $tName = (string) data_get($col, 'TABLE_NAME');
            $cName = (string) data_get($col, 'COLUMN_NAME');
            $dType = (string) data_get($col, 'DATA_TYPE');
            $cDef = (string) data_get($col, 'COLUMN_DEFAULT', '');
            if (in_array($cName, ['password_algo', 'password_rehashed_at', 'login_pin_hash', 'must_reset_password', 'remember_token', 'revision', 'client_operation_id', 'table_type', 'sale_time'], true)) {
                continue;
            }
            $sigParts[] = "{$tName}.{$cName}:{$dType}";
            if (str_contains($cDef, '0000-00-00')) {
                $zeroDates[] = "{$tName}.{$cName}={$cDef}";
            }
        }

        return [
            'database' => $dbName,
            'mysql_version' => $mysqlVersion,
            'sql_mode' => $sqlMode,
            'table_count' => count($tableNames),
            'missing_required_tables' => $missing,
            'fingerprint' => hash('sha256', implode('|', $sigParts)),
            'zero_date_defaults' => $zeroDates,
        ];
    }
}
