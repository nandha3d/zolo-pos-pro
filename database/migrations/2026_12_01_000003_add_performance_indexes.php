<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $indexes = [
            ['tbl_sales', 'zolo_sales_comp_out_date_idx', ['company_id', 'outlet_id', 'sale_date', 'del_status']],
            ['tbl_kitchen_sales', 'zolo_ksales_comp_out_stat_idx', ['company_id', 'outlet_id', 'del_status', 'order_status']],
            ['tbl_sale_consumptions_of_menus', 'zolo_scm_out_ing_del_idx', ['outlet_id', 'ingredient_id', 'del_status']],
            ['tbl_sale_consumptions_of_modifiers_of_menus', 'zolo_scmm_out_ing_del_idx', ['outlet_id', 'ingredient_id', 'del_status']],
            ['tbl_purchase_ingredients', 'zolo_pi_out_ing_del_idx', ['outlet_id', 'ingredient_id', 'del_status']],
            ['tbl_waste_ingredients', 'zolo_wi_out_ing_del_idx', ['outlet_id', 'ingredient_id', 'del_status']],
            ['tbl_inventory_adjustment_ingredients', 'zolo_iai_out_ing_del_idx', ['outlet_id', 'ingredient_id', 'del_status']],
            ['tbl_transfer_ingredients', 'zolo_ti_ing_to_from_idx', ['ingredient_id', 'to_outlet_id', 'from_outlet_id', 'del_status']],
        ];

        $dbName = DB::getDatabaseName();
        foreach ($indexes as [$table, $indexName, $columns]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $exists = DB::table('information_schema.STATISTICS')
                ->where('TABLE_SCHEMA', $dbName)
                ->where('TABLE_NAME', $table)
                ->where('INDEX_NAME', $indexName)
                ->exists();

            if (! $exists) {
                Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName): void {
                    $blueprint->index($columns, $indexName);
                });
            }
        }
    }

    public function down(): void
    {
        if (app()->isProduction()) {
            return;
        }
    }
};
