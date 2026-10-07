<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Api\V1\RevenueSharing\RevenueShareController;

/*
|--------------------------------------------------------------------------
| API v1: Revenue sharing (finance staff and operator users)
|--------------------------------------------------------------------------
| Loaded by RevenueSharingServiceProvider under prefix api/v1, names api.v1.*.
| Staff keys (revenue_share.key) need revenue_share:read / revenue_share:write.
| Allocations and writes are finance-only; operators see aggregates and their
| own statement and settlements.
*/

Route::middleware('throttle:api-tier')->prefix('revenue-share')->name('revenue-share.')->group(function (): void {
    Route::middleware(['revenue_share.key:revenue_share:read', 'api.etag'])->group(function (): void {
        Route::get('/summary', [RevenueShareController::class, 'summary'])->name('summary');
        Route::get('/allocations', [RevenueShareController::class, 'allocations'])->name('allocations');
        Route::get('/settlements', [RevenueShareController::class, 'settlements'])->name('settlements');
        Route::get('/rules', [RevenueShareController::class, 'rules'])->name('rules');
        Route::get('/statements/{beneficiary}', [RevenueShareController::class, 'statement'])->where('beneficiary', '[a-z0-9_]{1,40}')->name('statement');
    });

    Route::middleware('revenue_share.key:revenue_share:write')->group(function (): void {
        Route::post('/settlements', [RevenueShareController::class, 'storeSettlement'])->name('settlements.store');
    });
});
