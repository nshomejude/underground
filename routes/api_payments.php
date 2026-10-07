<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Api\V1\Payments\PaymentController;

/*
|--------------------------------------------------------------------------
| API v1: Payments (loaded by PaymentsServiceProvider; prefix /api/v1, names api.v1.*)
|--------------------------------------------------------------------------
*/

Route::middleware(['api.key', 'throttle:api-tier', 'api.meter'])->group(function (): void {
    Route::middleware(['api.scope:payments:read', 'api.etag'])->group(function (): void {
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('/payments/{id}', [PaymentController::class, 'show'])->name('payments.show');
    });

    Route::post('/payments', [PaymentController::class, 'store'])
        ->middleware(['api.scope:payments:write', 'throttle:10,1'])->name('payments.store');
});
