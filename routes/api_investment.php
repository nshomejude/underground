<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Infrastructure\Investment\Http\Api\FinancialsApiController;
use Infrastructure\Investment\Http\Api\InvestmentApiController;

/*
|--------------------------------------------------------------------------
| API v1: Investment (funding rounds, interests, data rooms) and company financials
|--------------------------------------------------------------------------
| Loaded by InvestmentServiceProvider under prefix api/v1, names api.v1.*, middleware group `api`.
*/

Route::middleware(['api.key', 'throttle:api-tier', 'api.meter'])->group(function (): void {
    Route::middleware(['api.scope:investment:read', 'api.etag'])->group(function (): void {
        Route::get('/investment-opportunities', [InvestmentApiController::class, 'index'])->name('investment.index');
        Route::get('/investment-opportunities/mine', [InvestmentApiController::class, 'mine'])->name('investment.mine');
        Route::get('/investment-opportunities/{opportunity}', [InvestmentApiController::class, 'show'])->whereNumber('opportunity')->name('investment.show');
        Route::get('/investment-opportunities/{opportunity}/interests', [InvestmentApiController::class, 'interests'])->whereNumber('opportunity')->name('investment.interests.index');
        Route::get('/investment-interests/mine', [InvestmentApiController::class, 'myInterests'])->name('investment.interests.mine');
    });

    Route::middleware('api.scope:investment:read')->group(function (): void {
        Route::get('/investment-opportunities/{opportunity}/documents/{document}', [InvestmentApiController::class, 'document'])
            ->whereNumber(['opportunity', 'document'])->name('investment.documents.show');
    });

    Route::middleware('api.scope:investment:write')->group(function (): void {
        Route::post('/investment-opportunities', [InvestmentApiController::class, 'store'])->name('investment.store');
        Route::patch('/investment-opportunities/{opportunity}', [InvestmentApiController::class, 'update'])->whereNumber('opportunity')->name('investment.update');
        Route::post('/investment-opportunities/{opportunity}/publish', [InvestmentApiController::class, 'publish'])->whereNumber('opportunity')->name('investment.publish');
        Route::post('/investment-opportunities/{opportunity}/close', [InvestmentApiController::class, 'close'])->whereNumber('opportunity')->name('investment.close');
        Route::put('/investment-opportunities/{opportunity}/follow', [InvestmentApiController::class, 'follow'])->whereNumber('opportunity')->name('investment.follow');
        Route::delete('/investment-opportunities/{opportunity}/follow', [InvestmentApiController::class, 'unfollow'])->whereNumber('opportunity')->name('investment.unfollow');
        Route::post('/investment-opportunities/{opportunity}/interests', [InvestmentApiController::class, 'expressInterest'])->whereNumber('opportunity')->name('investment.interests.store');
        Route::post('/investment-opportunities/{opportunity}/interests/{interest}/decision', [InvestmentApiController::class, 'decide'])
            ->whereNumber(['opportunity', 'interest'])->name('investment.interests.decide');
    });

    Route::middleware(['api.scope:financials:read', 'api.etag'])->group(function (): void {
        Route::get('/companies/me/financials', [FinancialsApiController::class, 'index'])->name('financials.index');
        Route::get('/companies/me/financials/{year}', [FinancialsApiController::class, 'show'])->whereNumber('year')->name('financials.show');
        Route::get('/analytics/company-growth', [FinancialsApiController::class, 'growth'])->name('analytics.company-growth');
    });

    Route::middleware('api.scope:financials:write')->group(function (): void {
        Route::put('/companies/me/financials/{year}', [FinancialsApiController::class, 'save'])->whereNumber('year')->name('financials.save');
        Route::delete('/companies/me/financials/{year}', [FinancialsApiController::class, 'destroy'])->whereNumber('year')->name('financials.destroy');
        Route::post('/companies/me/financials/{year}/submit', [FinancialsApiController::class, 'submit'])->whereNumber('year')->name('financials.submit');
    });
});
