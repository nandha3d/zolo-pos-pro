<?php

use App\Http\Controllers\Billing\SaasBillingWebhookController;
use App\Http\Controllers\Payments\PaymentController;
use Illuminate\Support\Facades\Route;

// Merchant POS payment gateway webhooks (explicit provider signature + dedup per outlet/company)
Route::prefix('webhooks/{provider}')
    ->whereIn('provider', ['stripe', 'razorpay', 'paypal'])
    ->middleware('throttle:120,1')
    ->group(function (): void {
        Route::post('/{companyId?}', [PaymentController::class, 'webhook'])
            ->whereNumber('companyId')
            ->name('webhooks.provider');
    });

// Isolated Platform SaaS subscription billing webhooks
Route::prefix('webhooks/saas/{provider}')
    ->whereIn('provider', ['stripe', 'razorpay', 'paypal'])
    ->middleware('throttle:120,1')
    ->group(function (): void {
        Route::post('/', [SaasBillingWebhookController::class, 'handle'])->name('webhooks.saas.provider');
    });
