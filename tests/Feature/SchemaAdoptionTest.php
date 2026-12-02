<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class SchemaAdoptionTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    public function test_schema_preflight_passes_on_mysql84_and_preserves_all_v78_tables(): void
    {
        $exit = Artisan::call('zolo:schema:preflight');
        $this->assertSame(0, $exit);

        $output = Artisan::output();
        $this->assertStringContainsString('ONLY_FULL_GROUP_BY', $output);
        $this->assertStringContainsString('Zero-Date Defaults      | none', $output);
        $this->assertStringContainsString('Missing Required Tables | none', $output);
    }

    public function test_legacy_db_adoption_preserves_existing_rows_and_runs_idempotently(): void
    {
        $tempDb = 'zolo_pos_adopt_test';
        $cfg = config('database.connections.mysql');
        $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', (string) $cfg['host'], (string) $cfg['port']);
        $pdo = new \PDO($dsn, (string) $cfg['username'], (string) $cfg['password'], [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo->exec("DROP DATABASE IF EXISTS `{$tempDb}`");
        $pdo->exec("CREATE DATABASE `{$tempDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        try {
            $rawSql = str_replace('utf8mb4_unicode_nopad_ci', 'utf8mb4_unicode_ci', (string) json_decode((string) file_get_contents(base_path('main_script/install/db.json')), true)['database']);
            $rawSql = str_replace(["\r\n", "\r"], "\n", $rawSql);

            $pdo->exec("USE `{$tempDb}`");
            foreach (preg_split('/;\s*\n/', $rawSql) ?: [] as $stmt) {
                $t = trim($stmt);
                if ($t !== '') {
                    $pdo->exec($t);
                }
            }

            $beforeUsers = (int) $pdo->query('SELECT COUNT(*) FROM `tbl_users`')->fetchColumn();
            $beforeAccess = (int) $pdo->query('SELECT COUNT(*) FROM `tbl_access`')->fetchColumn();

            config(['database.connections.legacy_adopt_test' => array_merge($cfg, ['database' => $tempDb])]);

            $exit1 = Artisan::call('zolo:schema:adopt-legacy', ['--connection' => 'legacy_adopt_test']);
            $this->assertSame(0, $exit1);

            $exit2 = Artisan::call('zolo:schema:adopt-legacy', ['--connection' => 'legacy_adopt_test']);
            $this->assertSame(0, $exit2);

            $afterUsers = (int) $pdo->query("SELECT COUNT(*) FROM `{$tempDb}`.`tbl_users`")->fetchColumn();
            $afterAccess = (int) $pdo->query("SELECT COUNT(*) FROM `{$tempDb}`.`tbl_access`")->fetchColumn();

            $this->assertSame($beforeUsers, $afterUsers);
            $this->assertSame($beforeAccess, $afterAccess);
            $this->assertGreaterThan(0, (int) $pdo->query("SELECT COUNT(*) FROM `{$tempDb}`.`zolo_schema_versions`")->fetchColumn());
        } finally {
            DB::purge('legacy_adopt_test');
            $pdo->exec("DROP DATABASE IF EXISTS `{$tempDb}`");
        }
    }
}
