<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\TenantContext;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class WebPagesRenderTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    public function test_guest_is_redirected_from_authenticated_screens_and_login_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee('Login to Continue');
        $this->get('/forgot-password')->assertOk()->assertSee('Reset Password');
        $this->get('/subscription/locked')->assertOk()->assertSee('Subscription Renewal Required');
        $this->get('/online-order')->assertOk();
        $this->get('/customer-display')->assertOk();

        foreach (['/dashboard', '/pos', '/kitchen', '/bar', '/waiter', '/tables', '/sales', '/settings', '/catalog', '/inventory', '/reports', '/outlets', '/users', '/register'] as $route) {
            $this->get($route)->assertRedirect('/login');
        }
    }

    public function test_authenticated_admin_renders_all_screens_and_components_cleanly(): void
    {
        /** @var ZoloUser $admin */
        $admin = app(TenantContext::class)->runInSystemScope(static fn () => ZoloUser::query()->findOrFail(2));

        $this->actingAs($admin);

        foreach ([
            '/dashboard' => 'Dashboard',
            '/pos' => 'Order Cart',
            '/kitchen' => 'Kitchen Display',
            '/bar' => 'Bar Display',
            '/waiter' => 'Waiter Panel',
            '/tables' => 'Floor Layout',
            '/sales' => 'Sale List',
            '/catalog' => 'Food Menus',
            '/inventory' => 'Ingredients',
            '/reports' => 'Daily Summary',
            '/outlets' => 'Outlets',
            '/users' => 'Staff',
            '/register' => 'Cash Register',
            '/settings' => 'System & ZATCA Settings',
            '/Dashboard/dashboard' => 'Dashboard',
            '/Sale/POS' => 'Order Cart',
        ] as $path => $expectedText) {
            $this->get($path)->assertOk()->assertSee($expectedText, false);
        }
    }

    public function test_web_login_form_authenticates_redirects_and_logs_out(): void
    {
        $bad = $this->post('/login', [
            'email_address' => 'cashier@zolo.test',
            'password' => 'WrongPass123!',
        ]);
        $bad->assertRedirect('/login');
        $this->assertGuest();

        $ok = $this->post('/login', [
            'email_address' => 'admin@zolo.test',
            'password' => 'ZoloPass123!',
        ]);
        $ok->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $this->get('/api/v1/pos/catalog')->assertOk();

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_cashier_cannot_open_admin_settings_or_users_pages(): void
    {
        /** @var ZoloUser $cashier */
        $cashier = app(TenantContext::class)->runInSystemScope(static fn () => ZoloUser::query()->findOrFail(4));

        $this->actingAs($cashier);
        $this->get('/pos')->assertOk();
        $this->get('/settings')->assertStatus(403);
        $this->get('/users')->assertStatus(403);
    }
}
