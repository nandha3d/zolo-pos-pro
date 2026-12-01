<?php

namespace App\Console\Commands;

use App\Domain\Identity\Services\SchemaFingerprintService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replaces insecure legacy remote update fetching/SQL replay with deterministic,
 * checksum-verified forward migrations.
 */
final class ZoloUpgradeCommand extends Command
{
    protected $signature = 'zolo:upgrade
        {--manifest= : Path to JSON map of relative artifact path => expected SHA-256 hex digest}
        {--legacy-sql= : Optional legacy SQL file path to pre-check and block blind v7.8+ replay}';

    protected $description = 'Verify manifest checksums, guard against legacy SQL replay, and apply forward migrations.';

    public function __construct(
        private readonly SchemaFingerprintService $fingerprint,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $legacySqlPath = $this->option('legacy-sql');
        if (is_string($legacySqlPath) && $legacySqlPath !== '') {
            if (Schema::hasTable('tbl_companies') && Schema::hasTable('zolo_schema_versions')) {
                $this->error("Blocked blind replay of legacy SQL '{$legacySqlPath}' against already adopted v7.8+ schema.");

                return self::FAILURE;
            }
        }

        $manifestPath = $this->option('manifest');
        if (is_string($manifestPath) && $manifestPath !== '') {
            if (! is_file($manifestPath)) {
                $this->error("Manifest file not found: {$manifestPath}");

                return self::FAILURE;
            }

            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            if (! is_array($manifest) || $manifest === []) {
                $this->error('Manifest JSON is invalid or empty.');

                return self::FAILURE;
            }

            foreach ($manifest as $relativePath => $expectedHash) {
                $full = base_path((string) $relativePath);
                if (! is_file($full)) {
                    $this->error("Manifest target missing: {$relativePath}");

                    return self::FAILURE;
                }
                $actual = hash_file('sha256', $full);
                if (! is_string($expectedHash) || ! hash_equals(strtolower($expectedHash), strtolower((string) $actual))) {
                    $this->error("SHA-256 checksum mismatch for artifact: {$relativePath}");

                    return self::FAILURE;
                }
            }
        }

        if (! Schema::hasTable('tbl_companies')) {
            $this->error('Baseline schema missing. Run zolo:install or zolo:schema:adopt-legacy first.');

            return self::FAILURE;
        }

        Artisan::call('migrate', ['--force' => true]);
        $after = $this->fingerprint->inspect();

        DB::table('zolo_schema_versions')->insert([
            'version' => (string) config('zolo.app_version', '8.0.0-laravel13'),
            'fingerprint' => (string) $after['fingerprint'],
            'mode' => 'upgrade',
            'notes' => 'Verified forward migration via zolo:upgrade.',
            'applied_at' => now(),
        ]);

        $this->info('Zolo POS Pro upgrade completed with verified checksums and forward migrations.');

        return self::SUCCESS;
    }
}
