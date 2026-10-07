<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Api\V1\Dues\DuesController;
use Interfaces\Http\Api\V1\Dues\SubscriptionController;

/*
|--------------------------------------------------------------------------
| API v1: dues, subscriptions and plan checkout (loaded by DuesServiceProvider)
|--------------------------------------------------------------------------
*/

Route::middleware(['api.key', 'throttle:api-tier', 'api.meter'])->group(function (): void {
    Route::middleware(['api.scope:dues:read', 'api.etag'])->group(function (): void {
        Route::get('/dues', [DuesController::class, 'index'])->name('dues.index');
        Route::get('/dues/{id}', [DuesController::class, 'show'])->whereNumber('id')->name('dues.show');
    });
    Route::post('/dues/{id}/pay', [DuesController::class, 'pay'])
        ->whereNumber('id')->middleware('api.scope:dues:write')->name('dues.pay');

    Route::get('/subscriptions/me', [SubscriptionController::class, 'me'])
        ->middleware(['api.scope:subscriptions:read', 'api.etag'])->name('subscriptions.me');
    Route::post('/plans/{id}/checkout', [SubscriptionController::class, 'checkout'])
        ->whereNumber('id')->middleware('api.scope:plans:write')->name('plans.checkout');
});
