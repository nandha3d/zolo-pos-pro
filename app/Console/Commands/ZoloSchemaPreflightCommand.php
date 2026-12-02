<?php

namespace App\Console\Commands;

use App\Domain\Identity\Services\SchemaFingerprintService;
use Illuminate\Console\Command;

final class ZoloSchemaPreflightCommand extends Command
{
    protected $signature = 'zolo:schema:preflight {--connection= : Database connection name}';

    protected $description = 'Inspect MySQL version, sql_mode, v7.8 baseline fingerprint, and zero-date hazards without mutating data.';

    public function handle(SchemaFingerprintService $service): int
    {
        $connOption = $this->option('connection');
        $connection = is_string($connOption) && $connOption !== '' ? $connOption : null;
        $report = $service->inspect($connection);

        $this->table(
            ['Metric', 'Value'],
            [
                ['Database', $report['database']],
                ['MySQL Version', $report['mysql_version']],
                ['SQL Mode', $report['sql_mode']],
                ['tbl_* Tables', (string) $report['table_count']],
                ['Fingerprint', $report['fingerprint']],
                ['Missing Required Tables', $report['missing_required_tables'] === [] ? 'none' : implode(', ', $report['missing_required_tables'])],
                ['Zero-Date Defaults', $report['zero_date_defaults'] === [] ? 'none' : implode(', ', $report['zero_date_defaults'])],
            ]
        );

        if ($report['missing_required_tables'] !== []) {
            $this->warn('Database does not contain all required v7.8 baseline tables yet.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
