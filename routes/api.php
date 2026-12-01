<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Identity\RoleController;
use App\Http\Controllers\Identity\UserController;
use App\Http\Controllers\Outlet\AreaController;
use App\Http\Controllers\Outlet\CounterController;
use App\Http\Controllers\Outlet\OutletController;
use App\Http\Controllers\Outlet\PrinterController;
use App\Http\Controllers\Outlet\TableController;
use App\Http\Controllers\Settings\SettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', [HealthController::class, 'ready'])->name('api.health');

    // Public auth & SaaS signup endpoints (rate-limited)
    Route::post('/auth/login', [AuthController::class, 'login'])->name('api.auth.login');
    Route::post('/auth/waiter-login-check', [AuthController::class, 'waiterLoginCheck'])->name('api.auth.waiter-login');
    Route::post('/auth/forgot-password/request', [AuthController::class, 'forgotPasswordStepOne'])->name('api.auth.forgot.request');
    Route::post('/auth/forgot-password/complete', [AuthController::class, 'forgotPasswordStepDone'])->name('api.auth.forgot.complete');
    Route::match(['GET', 'POST'], '/saas/singup', [AuthController::class, 'singup'])->name('api.saas.singup');

    // Authenticated tenant-scoped routes
    Route::middleware(['auth:sanctum', 'tenant.context', 'demo.guard'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
        Route::get('/auth/me', [AuthController::class, 'me'])->name('api.auth.me');
        Route::post('/auth/select-outlet', [AuthController::class, 'selectOutlet'])->name('api.auth.select-outlet');
        Route::post('/auth/change-password', [AuthController::class, 'changePassword'])->name('api.auth.change-password');
        Route::post('/auth/change-pin', [AuthController::class, 'changePin'])->name('api.auth.change-pin');

        // Users & Roles
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{id}', [UserController::class, 'update']);
        Route::post('/users/{id}/activate', [UserController::class, 'setActiveStatus'])->defaults('status', 'Active');
        Route::post('/users/{id}/deactivate', [UserController::class, 'setActiveStatus'])->defaults('status', 'Inactive');
        Route::delete('/users/{id}', [UserController::class, 'destroy']);

        Route::get('/roles', [RoleController::class, 'index']);
        Route::post('/roles', [RoleController::class, 'store']);
        Route::put('/roles/{id}', [RoleController::class, 'update']);
        Route::delete('/roles/{id}', [RoleController::class, 'destroy']);

        // Outlets, Counters, Areas, Tables, Printers
        Route::get('/outlets', [OutletController::class, 'index']);
        Route::post('/outlets', [OutletController::class, 'store']);
        Route::put('/outlets/{id}', [OutletController::class, 'update']);
        Route::delete('/outlets/{id}', [OutletController::class, 'destroy']);

        Route::get('/counters', [CounterController::class, 'index']);
        Route::post('/counters', [CounterController::class, 'store']);
        Route::delete('/counters/{id}', [CounterController::class, 'destroy']);

        Route::get('/areas', [AreaController::class, 'index']);
        Route::post('/areas', [AreaController::class, 'store']);
        Route::delete('/areas/{id}', [AreaController::class, 'destroy']);

        Route::get('/tables', [TableController::class, 'index']);
        Route::post('/tables', [TableController::class, 'store']);
        Route::delete('/tables/{id}', [TableController::class, 'destroy']);

        Route::get('/printers', [PrinterController::class, 'index']);
        Route::post('/printers', [PrinterController::class, 'store']);
        Route::delete('/printers/{id}', [PrinterController::class, 'destroy']);

        // Settings, Tax, WhiteLabel, Plugins
        Route::get('/settings', [SettingsController::class, 'show']);
        Route::put('/settings', [SettingsController::class, 'update']);
        Route::put('/settings/tax', [SettingsController::class, 'updateTax']);
        Route::put('/settings/white-label', [SettingsController::class, 'updateWhiteLabel']);
        Route::get('/plugins', [SettingsController::class, 'plugins']);
    });
});
