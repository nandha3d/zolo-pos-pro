<?php

namespace Tests\Concerns;

use Database\Seeders\SanitizedBaselineSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;

/**
 * Ensures MySQL 8.4 schema and sanitized baseline fixture are initialized BEFORE
 * DatabaseTransactions starts, preventing DDL implicit commits inside test transactions.
 */
trait UsesBaselineDatabase
{
    use DatabaseTransactions {
        beginDatabaseTransaction as protected parentBeginDatabaseTransaction;
    }

    public function beginDatabaseTransaction(): void
    {
        $this->setUpUsesBaselineDatabase();
        $this->parentBeginDatabaseTransaction();
    }

    protected function setUpUsesBaselineDatabase(): void
    {
        if (empty($_SERVER['ZOLO_BASELINE_BOOTSTRAPPED'])) {
            Artisan::call(app()->environment('testing') ? 'migrate:fresh' : 'migrate', ['--force' => true]);
            Artisan::call('db:seed', ['--class' => SanitizedBaselineSeeder::class, '--force' => true]);
            $_SERVER['ZOLO_BASELINE_BOOTSTRAPPED'] = true;
        }
    }
}
