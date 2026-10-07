<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\NetworkAnalyticsController;
use App\Http\Controllers\Network\DealPagesController;
use App\Http\Controllers\Network\OpportunityPagesController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| B2B opportunities, deal pipeline, match feedback and admin analytics (web)
|--------------------------------------------------------------------------
| Loaded by OpportunitiesServiceProvider. Pages dispatch the same commands
| and queries as /api/v1/opportunities, /api/v1/deals and /api/v1/matches.
*/

Route::middleware('web')->group(function (): void {
    Route::middleware(['auth', 'member.approved'])->group(function (): void {
        Route::get('/account/opportunities', [OpportunityPagesController::class, 'index'])->name('opportunities.index');
        Route::post('/account/opportunities', [OpportunityPagesController::class, 'store'])
            ->middleware('throttle:20,1')->name('opportunities.store');
        Route::get('/account/opportunities/{id}', [OpportunityPagesController::class, 'show'])->whereNumber('id')->name('opportunities.show');
        Route::post('/account/opportunities/{id}/respond', [OpportunityPagesController::class, 'respond'])
            ->whereNumber('id')->middleware('throttle:30,1')->name('opportunities.respond');
        Route::post('/account/opportunities/{id}/status', [OpportunityPagesController::class, 'status'])
            ->whereNumber('id')->middleware('throttle:30,1')->name('opportunities.status');
        Route::post('/account/opportunities/{id}/responses/{responseId}', [OpportunityPagesController::class, 'decide'])
            ->whereNumber(['id', 'responseId'])->middleware('throttle:60,1')->name('opportunities.decide');

        Route::get('/account/deals', [DealPagesController::class, 'index'])->name('deals.index');
        Route::post('/account/deals', [DealPagesController::class, 'store'])->middleware('throttle:30,1')->name('deals.store');
        Route::post('/account/deals/{id}/stage', [DealPagesController::class, 'stage'])
            ->whereNumber('id')->middleware('throttle:60,1')->name('deals.stage');

        Route::post('/network/matches/feedback', [OpportunityPagesController::class, 'feedback'])
            ->middleware('throttle:60,1')->name('network.matches.feedback');
    });

    Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin', 'two-factor.admin'])->group(function (): void {
        Route::get('/network/analytics', [NetworkAnalyticsController::class, 'index'])->name('network.analytics');
        Route::get('/network/analytics.csv', [NetworkAnalyticsController::class, 'csv'])->name('network.analytics.csv');
    });
});
