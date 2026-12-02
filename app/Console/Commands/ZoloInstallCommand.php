<?php

namespace App\Console\Commands;

use App\Domain\Identity\Services\SchemaFingerprintService;
use Database\Seeders\SanitizedBaselineSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-time CLI installer replacing legacy insecure web/step installer routes.
 */
final class ZoloInstallCommand extends Command
{
    protected $signature = 'zolo:install {--seed : Seed sanitized baseline fixture data}';

    protected $description = 'One-time protected CLI installer for Zolo POS Pro.';

    public function __construct(
        private readonly SchemaFingerprintService $fingerprint,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if (Schema::hasTable('zolo_schema_versions')) {
            $alreadyInstalled = DB::table('zolo_schema_versions')
                ->where('mode', 'install')
                ->exists();

            if ($alreadyInstalled) {
                $this->error('Zolo POS is already installed. Re-running zolo:install is blocked for safety.');

                return self::FAILURE;
            }
        }

        $preflight = $this->fingerprint->inspect();
        if (! str_contains($preflight['sql_mode'], 'ONLY_FULL_GROUP_BY') || $preflight['zero_date_defaults'] !== []) {
            $this->error('Database failed MySQL 8.4 preflight requirements.');

            return self::FAILURE;
        }

        Artisan::call('migrate', ['--force' => true]);

        if ((bool) $this->option('seed')) {
            Artisan::call('db:seed', ['--class' => SanitizedBaselineSeeder::class, '--force' => true]);
        }

        $after = $this->fingerprint->inspect();

        DB::table('zolo_schema_versions')->insert([
            'version' => (string) config('zolo.app_version', '8.0.0-laravel13'),
            'fingerprint' => (string) $after['fingerprint'],
            'mode' => 'install',
            'notes' => 'Completed one-time CLI installation via zolo:install.',
            'applied_at' => now(),
        ]);

        $this->info('Zolo POS Pro installation completed successfully.');

        return self::SUCCESS;
    }
}
