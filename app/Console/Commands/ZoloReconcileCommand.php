<?php

namespace App\Console\Commands;

use App\Domain\Reconciliation\Services\ReconciliationService;
use Illuminate\Console\Command;

final class ZoloReconcileCommand extends Command
{
    protected $signature = 'zolo:reconcile
        {--source=mysql : Source MySQL connection name}
        {--target=mysql : Target MySQL connection name}
        {--json : Emit machine-readable JSON}';

    protected $description = 'Verify per-table row counts, deterministic checksums, FK integrity, and exact financial/stock totals.';

    public function __construct(
        private readonly ReconciliationService $reconciler,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $source = (string) $this->option('source');
        $target = (string) $this->option('target');

        $report = $this->reconciler->reconcile($source, $target);

        if ((bool) $this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return $report['passed'] ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Check', 'Result'], [
            ['Source Database', $report['source_database']],
            ['Target Database', $report['target_database']],
            ['Legacy Tables Checked', (string) $report['table_count']],
            ['Missing Tables', (string) count($report['missing_tables'])],
            ['Row Count Mismatches', (string) count($report['count_mismatches'])],
            ['Checksum Mismatches', (string) count($report['checksum_mismatches'])],
            ['Financial/Stock Total Mismatches', (string) count($report['total_mismatches'])],
            ['Orphan FK Records', (string) array_sum($report['orphans'])],
            ['Overall Status', $report['passed'] ? 'PASS' : 'FAIL'],
        ]);

        return $report['passed'] ? self::SUCCESS : self::FAILURE;
    }
}
