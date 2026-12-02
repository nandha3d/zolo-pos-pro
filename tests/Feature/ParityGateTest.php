<?php

namespace Tests\Feature;

use Tests\TestCase;

final class ParityGateTest extends TestCase
{
    public function test_legacy_inventory_routes_and_openapi_agree(): void
    {
        $this->artisan('zolo:parity:check', ['--allow-open' => true])
            ->assertSuccessful();
    }

    public function test_missing_test_evidence_fails_the_gate(): void
    {
        $this->artisan('zolo:parity:check', [
            '--allow-open' => true,
            '--junit' => [base_path('tests/missing-parity-result.xml')],
        ])->assertFailed();
    }
}
