<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Api\V1\Benefits\BenefitController;

/*
|--------------------------------------------------------------------------
| API v1: Benefits (loaded by BenefitsServiceProvider under /api/v1, api.v1.*)
|--------------------------------------------------------------------------
*/

Route::middleware(['api.key', 'throttle:api-tier', 'api.meter'])->group(function (): void {
    Route::middleware(['api.scope:benefits:read', 'api.etag'])->group(function (): void {
        Route::get('/benefits', [BenefitController::class, 'index'])->name('benefits.index');
        Route::get('/benefits/{benefit}', [BenefitController::class, 'show'])->name('benefits.show');
        Route::get('/vouchers/me', [BenefitController::class, 'vouchers'])->name('vouchers.me');
    });

    Route::post('/benefits/{benefit}/claim', [BenefitController::class, 'claim'])
        ->whereNumber('benefit')->middleware('api.scope:benefits:write')->name('benefits.claim');
});

// Partner operators and staff: a benefits:redeem key (staff scope, checked at request time).
Route::post('/vouchers/redeem', [BenefitController::class, 'redeem'])
    ->middleware(['api.staff:benefits:redeem', 'throttle:api-tier'])->name('vouchers.redeem');
