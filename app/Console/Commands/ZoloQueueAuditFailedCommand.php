<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inspects dead-letter failed queue jobs so operators never miss async messaging/outbox failures.
 */
final class ZoloQueueAuditFailedCommand extends Command
{
    protected $signature = 'zolo:queue:audit-failed {--json : Emit machine-readable JSON output}';

    protected $description = 'Summarize failed background jobs in the dead-letter queue.';

    public function handle(): int
    {
        if (! Schema::hasTable('failed_jobs')) {
            $this->warn('failed_jobs table does not exist.');

            return self::SUCCESS;
        }

        $rows = DB::table('failed_jobs')
            ->select('id', 'uuid', 'queue', 'payload', 'exception', 'failed_at')
            ->orderByDesc('id')
            ->get();

        $summary = [];
        foreach ($rows as $r) {
            $payload = json_decode((string) $r->payload, true);
            $jobName = is_array($payload) ? (string) ($payload['displayName'] ?? 'unknown') : 'unknown';
            $firstLine = strtok((string) $r->exception, "\n") ?: 'Unknown error';
            $summary[] = [
                'id' => (int) $r->id,
                'uuid' => (string) $r->uuid,
                'queue' => (string) $r->queue,
                'job' => $jobName,
                'error' => substr($firstLine, 0, 200),
                'failed_at' => (string) $r->failed_at,
            ];
        }

        if ((bool) $this->option('json')) {
            $this->line(json_encode(['count' => count($summary), 'jobs' => $summary], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->info('Failed queue jobs count: '.count($summary));
        if ($summary !== []) {
            $this->table(['ID', 'Queue', 'Job', 'Failed At', 'Error'], array_map(
                static fn (array $item): array => [$item['id'], $item['queue'], $item['job'], $item['failed_at'], $item['error']],
                $summary
            ));
        }

        return self::SUCCESS;
    }
}
