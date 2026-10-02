<?php

declare(strict_types=1);

use App\Http\Controllers\ApiKeyController;
use App\Http\Controllers\ApiUsageController;
use App\Http\Controllers\ApiWebhookController;
use App\Http\Controllers\DevelopersController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API product routes: member key management, usage, webhooks, developer docs
|--------------------------------------------------------------------------
| Loaded by Infrastructure\ApiProduct\ApiProductServiceProvider (web group applied here).
*/

Route::middleware('web')->group(function (): void {
    Route::get('/developers', [DevelopersController::class, 'show'])->name('developers');

    Route::middleware(['auth', 'member.approved'])->group(function (): void {
        Route::get('/account/api', [ApiKeyController::class, 'index'])->name('account.api');

        Route::prefix('account/api')->name('account.api.')->group(function (): void {
            Route::post('/keys', [ApiKeyController::class, 'store'])->middleware('throttle:20,1')->name('keys.store');
            Route::post('/keys/{key}/rotate', [ApiKeyController::class, 'rotate'])->whereNumber('key')->middleware('throttle:20,1')->name('keys.rotate');
            Route::delete('/keys/{key}', [ApiKeyController::class, 'revoke'])->whereNumber('key')->name('keys.revoke');

            Route::get('/usage', [ApiUsageController::class, 'show'])->name('usage');

            Route::get('/webhooks', [ApiWebhookController::class, 'index'])->name('webhooks');
            Route::post('/webhooks', [ApiWebhookController::class, 'store'])->middleware('throttle:20,1')->name('webhooks.store');
            Route::get('/webhooks/{endpoint}', [ApiWebhookController::class, 'show'])->whereNumber('endpoint')->name('webhooks.show');
            Route::patch('/webhooks/{endpoint}', [ApiWebhookController::class, 'update'])->whereNumber('endpoint')->name('webhooks.update');
            Route::delete('/webhooks/{endpoint}', [ApiWebhookController::class, 'destroy'])->whereNumber('endpoint')->name('webhooks.destroy');
            Route::post('/webhooks/{endpoint}/secret', [ApiWebhookController::class, 'rotateSecret'])->whereNumber('endpoint')->middleware('throttle:20,1')->name('webhooks.secret');
            Route::post('/webhooks/{endpoint}/deliveries/{delivery}/replay', [ApiWebhookController::class, 'replay'])
                ->whereNumber(['endpoint', 'delivery'])->middleware('throttle:30,1')->name('webhooks.replay');
        });
    });
});
