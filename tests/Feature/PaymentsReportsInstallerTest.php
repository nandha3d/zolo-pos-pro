<?php

namespace Tests\Feature;

use App\Domain\Settings\Services\TenantSettingsResolver;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;

final class PaymentsReportsInstallerTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    private function loginAs(string $email = 'admin@zolo.test'): string
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $res = $this->postJson('/api/v1/auth/login', [
            'email_address' => $email,
            'password' => 'ZoloPass123!',
            'device_name' => 'a06-test',
        ])->assertOk();

        return (string) $res->json('token');
    }

    public function test_cli_installer_reinstall_block_upgrade_guards_and_update_status(): void
    {
        // Legacy web installer must not exist
        $this->get('/install')->assertNotFound();

        DB::table('zolo_schema_versions')->where('mode', 'install')->delete();
        $this->assertSame(0, Artisan::call('zolo:install'));

        // Re-running once installed must fail safely
        $this->assertSame(1, Artisan::call('zolo:install'));

        // Blind replay of update_sql.sql on v7.8+ schema must be blocked
        $this->assertSame(1, Artisan::call('zolo:upgrade', ['--legacy-sql' => 'main_script/install/update_sql.sql']));

        // Manifest SHA-256 verification: mismatch fails, valid passes
        $badManifest = storage_path('framework/testing_bad_manifest.json');
        file_put_contents($badManifest, json_encode(['composer.json' => str_repeat('0', 64)], JSON_THROW_ON_ERROR));
        try {
            $this->assertSame(1, Artisan::call('zolo:upgrade', ['--manifest' => $badManifest]));

            $goodManifest = storage_path('framework/testing_good_manifest.json');
            file_put_contents($goodManifest, json_encode(['composer.json' => hash_file('sha256', base_path('composer.json'))], JSON_THROW_ON_ERROR));
            try {
                $this->assertSame(0, Artisan::call('zolo:upgrade', ['--manifest' => $goodManifest]));
            } finally {
                @unlink($goodManifest);
            }
        } finally {
            @unlink($badManifest);
        }

        // Only Super Admin may inspect read-only update status
        $adminToken = $this->loginAs('admin@zolo.test');
        $this->withToken($adminToken)->getJson('/api/v1/system/update-status')->assertStatus(403);

        $superToken = $this->loginAs('superadmin@zolo.test');
        $status = $this->withToken($superToken)->getJson('/api/v1/system/update-status')->assertOk();
        $this->assertFalse($status->json('data.remote_auto_update_enabled'));
    }

    public function test_stripe_paypal_razorpay_webhooks_signature_replay_mismatch_redirect_and_saas(): void
    {
        /** @var TenantSettingsResolver $resolver */
        $resolver = app(TenantSettingsResolver::class);
        $stripeSecret = 'whsec_test_stripe_secret_key_123';
        $razorSecret = 'rzp_test_webhook_secret_456';
        $paypalSecret = 'paypal_hmac_test_secret_789';

        DB::table('tbl_companies')->where('id', 1)->update([
            'payment_settings' => $resolver->encryptSecretPayload([
                'currency' => 'USD',
                'stripe' => ['secret_key' => 'sk_test_fake', 'webhook_secret' => $stripeSecret],
                'razorpay' => ['key_id' => 'rzp_id', 'key_secret' => 'rzp_sec', 'webhook_secret' => $razorSecret],
                'paypal' => ['client_id' => 'pp_id', 'client_secret' => 'pp_sec', 'webhook_hmac_secret' => $paypalSecret],
            ]),
        ]);

        // Create unpaid sale for $15.00
        $saleId = (int) DB::table('tbl_sales')->insertGetId([
            'customer_id' => '1', 'sale_no' => '000901', 'total_items' => 1,
            'sub_total' => 15.00, 'paid_amount' => 0.00, 'due_amount' => 15.00,
            'disc' => '0', 'disc_actual' => 0.00, 'vat' => 0.00, 'total_payable' => 15.00,
            'payment_method_id' => 2, 'close_time' => '12:00:00', 'table_id' => 1,
            'total_item_discount_amount' => 0.00, 'sub_total_with_discount' => 15.00,
            'sub_total_discount_amount' => 0.00, 'total_discount_amount' => 0.00,
            'sub_total_discount_value' => '0', 'sub_total_discount_type' => 'fixed',
            'sale_date' => now()->format('Y-m-d'), 'order_time' => '11:55:00',
            'user_id' => 2, 'waiter_id' => 5, 'outlet_id' => 1, 'company_id' => 1,
            'order_status' => 3, 'order_type' => 1, 'del_status' => 'Live', 'counter_id' => 1,
        ]);

        $token = $this->loginAs('admin@zolo.test');

        // Redirect return query flag must NOT settle sale without verified webhook
        $ret = $this->withToken($token)
            ->getJson("/api/v1/payments/return?reference_type=sale&reference_id={$saleId}&status=paid")
            ->assertOk();
        $this->assertFalse($ret->json('data.verified_paid'));
        $this->assertEquals(15.00, (float) DB::table('tbl_sales')->where('id', $saleId)->value('due_amount'));

        $payload = json_encode([
            'id' => 'evt_stripe_sale_901',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_test_901',
                    'payment_intent' => 'pi_test_901',
                    'amount_total' => 1500,
                    'currency' => 'usd',
                    'payment_status' => 'paid',
                    'metadata' => [
                        'company_id' => '1',
                        'outlet_id' => '1',
                        'reference_type' => 'sale',
                        'reference_id' => (string) $saleId,
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        // Bad Stripe signature => 400
        $this->call('POST', '/webhooks/stripe/1', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=deadbeef',
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(400);

        // Valid Stripe timestamped HMAC signature => 200 and settles due
        $ts = time();
        $sig = hash_hmac('sha256', "{$ts}.{$payload}", $stripeSecret);
        $this->call('POST', '/webhooks/stripe/1', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$ts},v1={$sig}",
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk()->assertJsonPath('data.idempotent', false);

        $this->assertEquals(0.0, (float) DB::table('tbl_sales')->where('id', $saleId)->value('due_amount'));
        $this->assertSame(1, DB::table('tbl_sale_payments')->where('sale_id', $saleId)->count());

        // Duplicate replay => 200 idempotent, still 1 payment row
        $this->call('POST', '/webhooks/stripe/1', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$ts},v1={$sig}",
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk()->assertJsonPath('data.idempotent', true);
        $this->assertSame(1, DB::table('tbl_sale_payments')->where('sale_id', $saleId)->count());

        // Currency / Amount / Tenant mismatch => 422
        $badAmountPayload = json_encode([
            'id' => 'evt_stripe_bad_amt',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_bad',
                    'amount_total' => 9900,
                    'currency' => 'usd',
                    'payment_status' => 'paid',
                    'metadata' => ['company_id' => '1', 'reference_type' => 'sale', 'reference_id' => (string) $saleId],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $sigBad = hash_hmac('sha256', "{$ts}.{$badAmountPayload}", $stripeSecret);
        $this->call('POST', '/webhooks/stripe/1', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$ts},v1={$sigBad}",
            'CONTENT_TYPE' => 'application/json',
        ], $badAmountPayload)->assertStatus(422);

        // Razorpay HMAC webhook renewing SaaS plan
        $planId = (int) DB::table('tbl_pricing_plans')->insertGetId([
            'plan_name' => 'Pro Plan', 'monthly_cost' => 49.00, 'price_for_month2' => 490.00,
            'number_of_maximum_users' => '50', 'number_of_maximum_outlets' => '5',
            'number_of_maximum_invoices' => '50000', 'del_status' => 'Live',
        ]);
        $rzpBody = json_encode([
            'event_id' => 'evt_rzp_saas_1',
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_rzp_1', 'amount' => 4900, 'currency' => 'USD', 'status' => 'captured',
                'notes' => ['company_id' => '1', 'reference_type' => 'saas_plan', 'reference_id' => (string) $planId],
            ]]],
        ], JSON_THROW_ON_ERROR);
        $rzpSig = hash_hmac('sha256', $rzpBody, $razorSecret);
        $this->call('POST', '/webhooks/razorpay/1', [], [], [], [
            'HTTP_X_RAZORPAY_SIGNATURE' => $rzpSig,
            'CONTENT_TYPE' => 'application/json',
        ], $rzpBody)->assertOk();

        $this->assertSame($planId, (int) DB::table('tbl_companies')->where('id', 1)->value('plan_id'));
        $this->assertSame('Yes', DB::table('tbl_companies')->where('id', 1)->value('payment_clear'));

        // PayPal verified HMAC signature webhook on sale #1 remaining/saas
        $ppBody = json_encode([
            'id' => 'WH-PAYPAL-2',
            'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
            'resource' => [
                'id' => 'CAP-2', 'status' => 'COMPLETED',
                'amount' => ['value' => '490.00', 'currency_code' => 'USD'],
                'custom_id' => json_encode(['company_id' => 1, 'reference_type' => 'saas_plan', 'reference_id' => $planId], JSON_THROW_ON_ERROR),
            ],
        ], JSON_THROW_ON_ERROR);
        $ppSig = hash_hmac('sha256', $ppBody, $paypalSecret);
        $this->call('POST', '/webhooks/paypal/1', [], [], [], [
            'HTTP_X_PAYPAL_HMAC_SHA256' => $ppSig,
            'CONTENT_TYPE' => 'application/json',
        ], $ppBody)->assertOk();
        $this->assertSame('365', DB::table('tbl_companies')->where('id', 1)->value('access_day'));
    }

    public function test_reports_strict_sql_outlet_isolation_exports_pdf_qr_and_messaging(): void
    {
        $adminToken = $this->loginAs('admin@zolo.test');

        $reportKeys = [
            'daily-summary', 'z-report', 'register', 'today', 'inventory', 'inventory-alert',
            'inventory-food-menu', 'sales-by-month', 'sales-by-date', 'detailed-sale',
            'food-menu-sales', 'food-menu-sales-by-category', 'food-menu-sale-details-by-category',
            'product-analysis', 'vat', 'tips', 'profit-loss', 'consumption', 'service-delivery-charge',
            'purchase-by-month', 'purchase-by-date', 'purchase-by-ingredient', 'detailed-purchase',
            'waste', 'expense', 'kitchen-performance', 'supplier-ledger', 'supplier-due',
            'customer-ledger', 'customer-due', 'loyalty-available', 'loyalty-usage',
            'attendance', 'audit-log', 'transfer', 'production',
        ];

        foreach ($reportKeys as $key) {
            $this->withToken($adminToken)
                ->getJson("/api/v1/reports/{$key}?start_date=2026-01-01&end_date=2026-12-31&date=2026-12-01")
                ->assertOk();
        }

        // CSV formula escaping & Dompdf Arabic RTL / 80mm / 58mm PDF exports
        DB::table('tbl_expenses')->insert([
            'date' => '2026-12-01', 'amount' => 10.00, 'note' => '=CMD|calc!A0',
            'user_id' => 2, 'outlet_id' => 1, 'del_status' => 'Live',
        ]);
        $csvRes = $this->withToken($adminToken)
            ->get('/api/v1/reports/expense?start_date=2026-12-01&end_date=2026-12-01&export=csv')
            ->assertOk();
        $this->assertStringContainsString("'=CMD|calc!A0", (string) $csvRes->getContent());

        $xlsxRes = $this->withToken($adminToken)
            ->get('/api/v1/reports/expense?start_date=2026-12-01&end_date=2026-12-01&export=xlsx')
            ->assertOk();
        $this->assertStringStartsWith('PK', (string) $xlsxRes->getContent());

        foreach (['a4', '80mm', '58mm'] as $paper) {
            $pdfRes = $this->withToken($adminToken)
                ->get("/api/v1/reports/daily-summary?date=2026-12-01&export=pdf&paper={$paper}&rtl=1")
                ->assertOk();
            $this->assertStringStartsWith('%PDF-1.', (string) $pdfRes->getContent());
        }

        $invPdf = $this->withToken($adminToken)->get('/api/v1/reports/sales/1/pdf?paper=80mm&rtl=1')->assertOk();
        $this->assertStringStartsWith('%PDF-1.', (string) $invPdf->getContent());

        $svgQr = $this->withToken($adminToken)->get('/api/v1/exports/qr?payload=ZATCA-TEST&format=svg')->assertOk();
        $this->assertStringContainsString('<svg', (string) $svgQr->getContent());

        $pngQr = $this->withToken($adminToken)->get('/api/v1/exports/qr?payload=ZATCA-TEST&format=png')->assertOk();
        $this->assertStringStartsWith("\x89PNG", (string) $pngQr->getContent());

        // Outlet-restricted manager blocked from Outlet 2 reports
        $mgrToken = $this->loginAs('manager@zolo.test');
        $this->withToken($mgrToken)->withHeader('X-Outlet-Id', '2')
            ->getJson('/api/v1/reports/daily-summary?date=2026-12-01')
            ->assertStatus(403);

        // Reset guard/header state when switching back to admin token
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        $this->withToken($adminToken)->getJson('/api/v1/dashboard/summary')->assertOk()
            ->assertJsonStructure(['data' => ['date', 'daily_summary', 'sales_by_date', 'low_stock_alert_count', 'top_menus']]);

        // Messaging: Twilio success & explicit 502 error propagation on failure
        /** @var TenantSettingsResolver $resolver */
        $resolver = app(TenantSettingsResolver::class);
        DB::table('tbl_companies')->where('id', 1)->update([
            'sms_service_provider' => 2,
            'sms_details' => $resolver->encryptSecretPayload([
                'provider' => 'twilio',
                'account_sid' => 'AC_TEST',
                'auth_token' => 'tok_test',
                'from' => '+15550009999',
            ]),
        ]);

        Http::fake([
            'api.twilio.com/*' => Http::sequence()
                ->push(['sid' => 'SM_OK_1'], 201)
                ->push(['message' => 'Gateway outage'], 500),
        ]);

        $this->withToken($adminToken)->postJson('/api/v1/messaging/sms', [
            'type' => 'custom',
            'recipient' => '+15551234567',
            'message' => 'Order ready',
        ])->assertOk()->assertJsonPath('data.sent', 1);

        $this->withToken($adminToken)->postJson('/api/v1/messaging/sms', [
            'type' => 'custom',
            'recipient' => '+15551234567',
            'message' => 'Should report failure',
        ])->assertStatus(502);

        $this->assertTrue(DB::table('tbl_audit_logs')->where('event_title', 'sms_failed')->exists());

        Mail::fake();
        $this->withToken($adminToken)->postJson('/api/v1/messaging/invoice-email', [
            'to_email' => 'guest@zolo.test',
            'sale_id' => 1,
        ])->assertOk()->assertJsonPath('data.status', 'sent');
    }
}
