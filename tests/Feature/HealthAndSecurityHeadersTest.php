<?php

namespace Tests\Feature;

use Tests\TestCase;

final class HealthAndSecurityHeadersTest extends TestCase
{
    public function test_health_endpoints_and_security_headers(): void
    {
        $live = $this->getJson('/health/live');
        $live->assertOk()
            ->assertJson(['status' => 'ok', 'service' => 'zolo-pos-pro'])
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $this->assertNotEmpty($live->headers->get('X-Request-Id'));
        $this->assertNotEmpty($live->headers->get('Content-Security-Policy-Report-Only'));

        $ready = $this->getJson('/health/ready');
        $ready->assertOk()
            ->assertJson(['status' => 'ready', 'database' => 'connected']);
    }
}
