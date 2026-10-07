<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Api\V1\Fees\FeesAdminApiController;
use Interfaces\Http\Api\V1\Fees\FeesApiController;

/*
|--------------------------------------------------------------------------
| API v1: fee schedule and print requests (loaded by FeesServiceProvider)
|--------------------------------------------------------------------------
| Printing prices are only returned by /print-requests/options.
*/

Route::middleware(['api.key', 'throttle:api-tier', 'api.meter'])->group(function (): void {
    Route::get('/fees', [FeesApiController::class, 'schedule'])->middleware(['api.scope:fees:read', 'api.etag'])->name('fees.index');

    Route::middleware(['api.scope:printing:read', 'api.etag'])->group(function (): void {
        Route::get('/print-requests/options', [FeesApiController::class, 'options'])->name('print-requests.options');
        Route::get('/print-requests', [FeesApiController::class, 'index'])->name('print-requests.index');
        Route::get('/print-requests/{id}', [FeesApiController::class, 'show'])->whereNumber('id')->name('print-requests.show');
    });
    Route::middleware('api.scope:printing:write')->group(function (): void {
        Route::post('/print-requests', [FeesApiController::class, 'store'])->name('print-requests.store');
        Route::post('/print-requests/{id}/pay', [FeesApiController::class, 'pay'])->whereNumber('id')->name('print-requests.pay');
        Route::post('/print-requests/{id}/cancel', [FeesApiController::class, 'cancel'])->whereNumber('id')->name('print-requests.cancel');
    });

    // Staff only (the key owner must be an admin; checked by the handlers).
    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/fees', [FeesAdminApiController::class, 'fees'])->middleware(['api.scope:fees:read', 'api.etag'])->name('fees.index');
        Route::put('/fees/tiers/{slug}', [FeesAdminApiController::class, 'saveTier'])->where('slug', '[a-z0-9-]{1,64}')->middleware('api.scope:fees:write')->name('fees.tiers.update');
        Route::put('/fees/prices/{code}', [FeesAdminApiController::class, 'savePrice'])->where('code', '[a-z_]{1,64}')->middleware('api.scope:fees:write')->name('fees.prices.update');
        Route::get('/print-requests', [FeesAdminApiController::class, 'queue'])->middleware(['api.scope:printing:read', 'api.etag'])->name('print-requests.index');
        Route::post('/print-requests/{id}/status', [FeesAdminApiController::class, 'advance'])->whereNumber('id')->middleware('api.scope:printing:write')->name('print-requests.status');
    });
});
