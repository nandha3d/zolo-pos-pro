<?php

use App\Http\Middleware\CorrelationIdMiddleware;
use App\Http\Middleware\DemoModeGuardMiddleware;
use App\Http\Middleware\IdempotencyMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\TenantOutletContextMiddleware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware(['api'])
                ->group(base_path('routes/webhooks.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([
            CorrelationIdMiddleware::class,
            SecurityHeadersMiddleware::class,
        ]);

        $middleware->alias([
            'tenant.context' => TenantOutletContextMiddleware::class,
            'demo.guard' => DemoModeGuardMiddleware::class,
            'idempotent' => IdempotencyMiddleware::class,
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
            if (($request->expectsJson() || $request->is('api/*')) && ! config('app.debug')) {
                $status = method_exists($e, 'getStatusCode') ? (int) $e->getStatusCode() : 500;
                if ($status >= 500) {
                    return response()->json([
                        'message' => 'Internal server error.',
                        'correlation_id' => $request->attributes->get('correlation_id'),
                    ], 500);
                }
            }

            return null;
        });
    })->create();
