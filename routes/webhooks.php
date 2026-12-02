<?php

use App\Http\Controllers\Payments\PaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('webhooks')
    ->middleware('throttle:60,1')
    ->group(function (): void {
        Route::post('/{provider}/{company}', [PaymentController::class, 'webhook'])
            ->whereIn('provider', ['stripe', 'paypal', 'razorpay'])
            ->whereNumber('company');
    });
