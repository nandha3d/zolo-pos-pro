<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Orders\PublicOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/health/live', [HealthController::class, 'live'])->name('health.live');
Route::get('/health/ready', [HealthController::class, 'ready'])->name('health.ready');

Route::get('/', function () {
    return response()->json([
        'service' => 'Zolo POS Pro',
        'version' => config('zolo.version'),
        'status' => 'ready',
    ]);
})->name('home');

// Legacy CodeIgniter compatibility aliases (CSRF-protected web mutations)
Route::post('/Authentication/loginCheck', [AuthController::class, 'login'])->name('legacy.login-check');
Route::post('/waiter-login-check', [AuthController::class, 'waiterLoginCheck'])->name('legacy.waiter-login-check');
Route::get('/access-denied', [AuthController::class, 'accessDenied'])->name('legacy.access-denied');
Route::post('/forgot-password-step-one', [AuthController::class, 'forgotPasswordStepOne'])->name('legacy.forgot-step-one');
Route::post('/forgot-password-step-final', [AuthController::class, 'forgotPasswordStepDone'])->name('legacy.forgot-step-final');
Route::match(['GET', 'POST'], '/singup', [AuthController::class, 'singup'])->name('legacy.singup');
Route::get('/plan', [AuthController::class, 'singup'])->name('legacy.plan');

// Scoped QR public entrypoints
Route::get('/invoice/{token}', [PublicOrderController::class, 'qrInvoice'])->name('legacy.qr-invoice');
Route::get('/order-status-screen-data', [PublicOrderController::class, 'orderStatusScreenData'])->name('legacy.order-status-data');

Route::middleware(['auth', 'tenant.context', 'demo.guard'])->group(function (): void {
    Route::post('/Authentication/logOut', [AuthController::class, 'logout'])->name('legacy.logout');
    Route::post('/online_order_logout', [AuthController::class, 'logout'])->name('legacy.online-logout');
    Route::post('/Authentication/changePassword', [AuthController::class, 'changePassword'])->name('legacy.change-password');
    Route::post('/Authentication/changePin', [AuthController::class, 'changePin'])->name('legacy.change-pin');
});
