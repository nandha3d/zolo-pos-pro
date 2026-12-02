<?php

namespace Tests\Feature;

use App\Domain\Security\Services\SafeArchiveValidator;
use App\Domain\Security\Services\SafeUrlValidator;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\UsesBaselineDatabase;
use Tests\TestCase;
use ZipArchive;

final class SecurityHardeningTest extends TestCase
{
    use UsesBaselineDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsesBaselineDatabase();
    }

    private function loginToken(string $email = 'admin@zolo.test'): string
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $res = $this->postJson('/api/v1/auth/login', [
            'email_address' => $email,
            'password' => 'ZoloPass123!',
            'device_name' => 'sec-test',
        ])->assertOk();

        return (string) $res->json('token');
    }

    public function test_idor_sqli_xss_and_csrf_protection(): void
    {
        // Tenant 2 admin attempting IDOR on Tenant 1 invoice & menu recipe
        $t2Token = $this->loginToken('admin2@tenant2.test');
        $this->withToken($t2Token)->getJson('/api/v1/pos/sales/1/invoice')->assertStatus(404);
        $this->withToken($t2Token)->putJson('/api/v1/catalog/menus/1/recipe', [
            'ingredients' => [['ingredient_id' => 1, 'consumption' => 99]],
        ])->assertStatus(404);

        // SQLi payloads in API filters & DB queries remain parameterized (zero 500, zero cross-tenant rows)
        $t1Token = $this->loginToken('admin@zolo.test');
        $sqli = $this->withToken($t1Token)
            ->getJson('/api/v1/reports/daily-summary?date='.urlencode("2026-12-01' OR '1'='1"))
            ->assertOk();
        $this->assertSame(0, $sqli->json('data.summary.orders_count'));

        $menus = $this->withToken($t1Token)
            ->getJson('/api/v1/catalog/menus?search='.urlencode("' OR '1'='1"))
            ->assertOk();
        foreach ($menus->json('data') as $menu) {
            $this->assertSame(1, $menu['company_id']);
        }

        // Login SQLi rejection
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $sqliLogin = $this->postJson('/api/v1/auth/login', [
            'email_address' => "' OR '1'='1",
            'password' => 'anything',
        ]);
        $this->assertTrue(in_array($sqliLogin->status(), [401, 422], true));

        // XSS output encoding in Blade & HTML exports
        $rendered = Blade::render('<span>{{ $payload }}</span>', ['payload' => '<script>alert(1)</script>']);
        $this->assertSame('<span>&lt;script&gt;alert(1)&lt;/script&gt;</span>', $rendered);

        // Web state-changing route preserves ValidateCsrfToken in web middleware group
        $route = Route::getRoutes()->getByName('legacy.change-password');
        $this->assertNotNull($route);
        $middleware = app(Router::class)->gatherRouteMiddleware($route);
        $this->assertTrue(in_array(ValidateCsrfToken::class, $middleware, true) || in_array('web', $route->gatherMiddleware(), true));
    }

    public function test_private_upload_polyglot_rejection_and_signed_download(): void
    {
        $token = $this->loginToken('admin@zolo.test');

        // Reject PHP extension
        $phpFile = UploadedFile::fake()->createWithContent('shell.php', '<?php system("id"); ?>');
        $this->withToken($token)->postJson('/api/v1/uploads', ['file' => $phpFile])->assertStatus(422);

        // Reject JPEG/PHP polyglot (valid JPEG magic bytes + embedded <?php)
        $polyglot = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00<?php phpinfo(); ?>\xFF\xD9";
        $polyFile = UploadedFile::fake()->createWithContent('poly.jpg', $polyglot);
        $this->withToken($token)->postJson('/api/v1/uploads', ['file' => $polyFile])->assertStatus(422);

        // Accept valid 1x1 PNG -> stores outside public/ -> signed download succeeds, unsigned 403
        $validPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
        $pngFile = UploadedFile::fake()->createWithContent('receipt_logo.png', (string) $validPng);
        $uploadRes = $this->withToken($token)->postJson('/api/v1/uploads', ['file' => $pngFile])->assertStatus(201);

        $filename = (string) $uploadRes->json('data.filename');
        $signedUrl = (string) $uploadRes->json('data.download_url');
        $companyPublicId = (string) (DB::table('tbl_companies')->where('id', 1)->value('public_id') ?? 'tenant_1');
        $privatePath = storage_path('app/private/tenants/'.$companyPublicId.'/uploads/'.$filename);

        try {
            $this->assertFileExists($privatePath);
            $this->assertFileDoesNotExist(public_path('uploads/'.$filename));

            // Unsigned/tampered URL must fail 403
            $tampered = preg_replace('/signature=[a-f0-9]+/i', 'signature='.str_repeat('0', 64), $signedUrl);
            $this->get((string) $tampered)->assertStatus(403);

            // Valid signed URL serves binary with nosniff header
            $dl = $this->get($signedUrl)->assertOk();
            $this->assertSame('nosniff', $dl->headers->get('X-Content-Type-Options'));
        } finally {
            @unlink($privatePath);
        }
    }

    public function test_zip_traversal_zip_bomb_and_ssrf_blocking(): void
    {
        /** @var SafeArchiveValidator $zipValidator */
        $zipValidator = app(SafeArchiveValidator::class);

        $traversalZip = storage_path('framework/testing_traversal.zip');
        $zip = new ZipArchive;
        $zip->open($traversalZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('../../evil.php', '<?php echo 1; ?>');
        $zip->close();

        try {
            $thrown = false;
            try {
                $zipValidator->validateZip($traversalZip);
            } catch (ValidationException) {
                $thrown = true;
            }
            $this->assertTrue($thrown, 'Traversal ZIP must be rejected.');
        } finally {
            @unlink($traversalZip);
        }

        // High-compression zip bomb guard (>100:1 ratio)
        $bombZip = storage_path('framework/testing_bomb.zip');
        $zip2 = new ZipArchive;
        $zip2->open($bombZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip2->addFromString('zeroes.txt', str_repeat('0', 500_000));
        $zip2->close();

        try {
            $thrownBomb = false;
            try {
                $zipValidator->validateZip($bombZip);
            } catch (ValidationException) {
                $thrownBomb = true;
            }
            $this->assertTrue($thrownBomb, 'Zip-bomb ratio ZIP must be rejected.');
        } finally {
            @unlink($bombZip);
        }

        /** @var SafeUrlValidator $urlValidator */
        $urlValidator = app(SafeUrlValidator::class);
        foreach ([
            'http://api.twilio.com/plain-http',
            'https://user:secret@api.twilio.com/creds',
            'https://169.254.169.254/latest/meta-data',
            'https://127.0.0.1:3307/',
            'https://10.0.0.1/internal',
            'https://localhost/admin',
        ] as $badUrl) {
            $blocked = false;
            try {
                $urlValidator->assertSafeOutboundUrl($badUrl);
            } catch (ValidationException) {
                $blocked = true;
            }
            $this->assertTrue($blocked, "SSRF URL was not blocked: {$badUrl}");
        }

        $safe = $urlValidator->assertSafeOutboundUrl('https://api.twilio.com/2010-04-01/Messages.json', ['api.twilio.com']);
        $this->assertSame('https://api.twilio.com/2010-04-01/Messages.json', $safe);
    }

    public function test_log_redaction_proof_app_debug_error_masking_and_queue_audit(): void
    {
        $sentinel = 'sec-audit-'.uniqid('', true);
        Log::channel('single')->info('Sensitive gateway diagnostic', [
            'marker' => $sentinel,
            'password' => 'UltraSecretPass999!',
            'pin' => '4321',
            'stripe_secret' => 'sk_live_never_log_this',
            'authorization' => 'Bearer top_secret_bearer_xyz',
        ]);

        $logPath = storage_path('logs/laravel.log');
        $this->assertFileExists($logPath);
        $lines = array_slice(file($logPath) ?: [], -25);
        $tail = implode('', $lines);

        $this->assertStringContainsString($sentinel, $tail);
        $this->assertStringContainsString('[REDACTED]', $tail);
        $this->assertStringNotContainsString('UltraSecretPass999!', $tail);
        $this->assertStringNotContainsString('sk_live_never_log_this', $tail);
        $this->assertStringNotContainsString('top_secret_bearer_xyz', $tail);

        // Non-debug unhandled exception response masks trace & SQL on /api/*
        Route::get('/api/v1/_test-internal-error', static function (): void {
            throw new \RuntimeException('Sensitive SQL detail leaked here');
        });
        config(['app.debug' => false]);
        $errRes = $this->getJson('/api/v1/_test-internal-error')->assertStatus(500);
        $this->assertSame('Internal server error.', $errRes->json('message'));
        $this->assertStringNotContainsString('Sensitive SQL detail', (string) $errRes->getContent());

        // Failed job inspection command
        $this->assertSame(0, Artisan::call('zolo:queue:audit-failed', ['--json' => true]));
        $decoded = json_decode(Artisan::output(), true);
        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('count', $decoded);
    }
}
