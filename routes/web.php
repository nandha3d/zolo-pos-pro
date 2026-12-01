<?php

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/health/live', [HealthController::class, 'live'])->name('health.live');
Route::get('/health/ready', [HealthController::class, 'ready'])->name('health.ready');

Route::get('/', function () {
    return response()->json([
        'service' => 'Zolo POS Pro',
        'version' => config('zolo.version'),
        'status' => 'bootstrapped',
    ]);
})->name('home');
