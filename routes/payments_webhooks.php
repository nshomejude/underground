<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Payments\PaymentWebhookController;

/*
|--------------------------------------------------------------------------
| Provider callbacks (loaded by PaymentsServiceProvider OUTSIDE the `web` group:
| no session, no CSRF). Authenticated by the per-intent HMAC in the URL plus the
| adapter's own check; always confirmed by re-querying the provider.
|--------------------------------------------------------------------------
*/

Route::post('/webhooks/payments/{provider}/{intent}/{signature}', PaymentWebhookController::class)
    ->where(['provider' => '[a-z0-9_]{1,30}', 'intent' => '[0-9A-Za-z]{26}', 'signature' => '[0-9a-f]{64}'])
    ->name('payments.webhook');
