<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (Schema::hasTable('tbl_users') && Schema::hasTable('tbl_companies')) {
            return;
        }

        /** @var array<int, string> $statements */
        $statements = require database_path('schema/legacy_v78_ddl.php');
        foreach ($statements as $sql) {
            DB::unprepared($sql);
        }
    }

    public function down(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Refusing to drop baseline legacy tables in production.');
        }

        /** @var array<int, string> $statements */
        $statements = require database_path('schema/legacy_v78_ddl.php');
        $tables = [];
        foreach ($statements as $sql) {
            if (preg_match('/^CREATE TABLE(?: IF NOT EXISTS)? `([^`]+)`/i', $sql, $matches)) {
                $tables[] = $matches[1];
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (array_reverse($tables) as $table) {
            Schema::dropIfExists($table);
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }
};
