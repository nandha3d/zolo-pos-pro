<?php

use Illuminate\Support\Facades\Route;

Route::prefix('webhooks')->name('webhooks.')->group(function (): void {
    // Payment provider webhooks are registered in A06 with provider HMAC signature verification.
});
