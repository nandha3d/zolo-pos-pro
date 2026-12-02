<?php

namespace App\Console\Commands;

use App\Domain\Identity\Services\SchemaFingerprintService;
use App\Domain\Identity\Services\TenantBackfillService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ZoloSchemaAdoptLegacyCommand extends Command
{
    protected $signature = 'zolo:schema:adopt-legacy {--connection= : Target database connection}';

    protected $description = 'Safely adopt an existing Zolo POS v7.8 database without recreating tbl_* tables, then apply expand-only additive migrations.';

    public function handle(SchemaFingerprintService $service): int
    {
        $connOption = $this->option('connection');
        $connection = is_string($connOption) && $connOption !== '' ? $connOption : null;
        $report = $service->inspect($connection);

        if ($report['missing_required_tables'] !== []) {
            $this->error('Cannot adopt legacy schema. Missing tables: '.implode(', ', $report['missing_required_tables']));

            return self::FAILURE;
        }

        if ($report['zero_date_defaults'] !== []) {
            $this->error('Zero-date defaults detected: '.implode(', ', $report['zero_date_defaults']));

            return self::FAILURE;
        }

        $conn = DB::connection($connection);
        if (! Schema::connection($connection)->hasTable('migrations')) {
            Artisan::call('migrate:install', array_filter(['--database' => $connection]));
        }

        $baselineMigration = '2026_12_01_000001_create_legacy_v78_baseline_schema';
        $alreadyRecorded = $conn->table('migrations')->where('migration', $baselineMigration)->exists();
        if (! $alreadyRecorded) {
            $maxBatch = (int) ($conn->table('migrations')->max('batch') ?? 0);
            $conn->table('migrations')->insert([
                'migration' => $baselineMigration,
                'batch' => $maxBatch + 1,
            ]);
            $this->info("Recorded baseline migration {$baselineMigration} without altering existing tbl_* tables.");
        }

        $exitCode = Artisan::call('migrate', array_filter([
            '--database' => $connection,
            '--force' => true,
        ]));
        $this->output->write(Artisan::output());

        if ($exitCode === self::SUCCESS && Schema::connection($connection)->hasTable('zolo_schema_versions')) {
            app(TenantBackfillService::class)->backfill($connection);
            $conn->table('zolo_schema_versions')->insert([
                'version' => '7.8-adopted',
                'fingerprint' => $report['fingerprint'],
                'mode' => 'adopt-legacy',
                'notes' => 'Adopted existing v7.8 database and applied additive migrations.',
                'applied_at' => now(),
            ]);
        }

        return $exitCode;
    }
}
