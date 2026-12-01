<?php

namespace Tests\Concerns;

use Database\Seeders\SanitizedBaselineSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;

/**
 * Ensures MySQL 8.4 schema and sanitized baseline fixture are initialized once per test run,
 * while isolating individual tests inside DB transactions.
 */
trait UsesBaselineDatabase
{
    use DatabaseTransactions;

    private static bool $baselineBootstrapped = false;

    protected function setUpUsesBaselineDatabase(): void
    {
        if (! self::$baselineBootstrapped) {
            Artisan::call('migrate', ['--force' => true]);
            Artisan::call('db:seed', ['--class' => SanitizedBaselineSeeder::class, '--force' => true]);
            self::$baselineBootstrapped = true;
        }
    }
}
