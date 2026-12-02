<?php

use App\Http\Middleware\CorrelationIdMiddleware;
use App\Http\Middleware\DemoModeGuardMiddleware;
use App\Http\Middleware\EnforceEntitlementMiddleware;
use App\Http\Middleware\EnsurePlatformAuthenticated;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdempotencyMiddleware;
use App\Http\Middleware\PlatformSessionCookieMiddleware;
use App\Http\Middleware\RequirePlatformMfa;
use App\Http\Middleware\RequirePlatformPermission;
use App\Http\Middleware\RequireTenantPermission;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\TenantOutletContextMiddleware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware(['api'])
                ->group(base_path('routes/webhooks.php'));

            Route::middleware(['platform'])
                ->group(base_path('routes/platform.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        $middleware->append([
            CorrelationIdMiddleware::class,
            SecurityHeadersMiddleware::class,
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->group('platform', [
            PlatformSessionCookieMiddleware::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
            SubstituteBindings::class,
        ]);

        $middleware->alias([
            'tenant.context' => TenantOutletContextMiddleware::class,
            'tenant.permission' => RequireTenantPermission::class,
            'demo.guard' => DemoModeGuardMiddleware::class,
            'idempotent' => IdempotencyMiddleware::class,
            'entitled' => EnforceEntitlementMiddleware::class,
            'platform.auth' => EnsurePlatformAuthenticated::class,
            'platform.mfa' => RequirePlatformMfa::class,
            'platform.permission' => RequirePlatformPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => $e->getMessage() ?: 'Forbidden.'], 403);
            }

            return null;
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($e instanceof ValidationException || $e instanceof AuthenticationException) {
                return null;
            }

            if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
                return null;
            }

            if (($request->expectsJson() || $request->is('api/*')) && ! config('app.debug')) {
                return response()->json([
                    'message' => 'Internal server error.',
                    'correlation_id' => $request->attributes->get('correlation_id'),
                ], 500);
            }

            return null;
        });
    })->create();
