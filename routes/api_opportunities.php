<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Api\V1\Opportunities\DealController;
use Interfaces\Http\Api\V1\Opportunities\MatchController;
use Interfaces\Http\Api\V1\Opportunities\OpportunityController;

/*
|--------------------------------------------------------------------------
| API v1: B2B opportunities, deal pipeline and matchmaking
|--------------------------------------------------------------------------
| Loaded by OpportunitiesServiceProvider under prefix /api/v1, names api.v1.*,
| middleware group `api`. Every route needs a key, a scope, the tier limiter
| and metering; reads carry ETags; unsafe calls honour Idempotency-Key.
*/

Route::prefix('api/v1')->name('api.v1.')->middleware(['api', 'api.key', 'throttle:api-tier', 'api.meter'])->group(function (): void {
    Route::middleware(['api.scope:opportunities:read', 'api.etag'])->group(function (): void {
        Route::get('/opportunities', [OpportunityController::class, 'index'])->name('opportunities.index');
        Route::get('/opportunities/{id}', [OpportunityController::class, 'show'])->whereNumber('id')->name('opportunities.show');
        Route::get('/opportunities/{id}/matches', [OpportunityController::class, 'matches'])->whereNumber('id')->name('opportunities.matches');
        Route::get('/opportunities/{id}/responses', [OpportunityController::class, 'responses'])->whereNumber('id')->name('opportunities.responses');
        Route::get('/matches/opportunities', [MatchController::class, 'opportunities'])->name('matches.opportunities');
    });

    Route::middleware('api.scope:opportunities:write')->group(function (): void {
        Route::post('/opportunities', [OpportunityController::class, 'store'])->name('opportunities.store');
        Route::patch('/opportunities/{id}', [OpportunityController::class, 'update'])->whereNumber('id')->name('opportunities.update');
        Route::post('/opportunities/{id}/status', [OpportunityController::class, 'close'])->whereNumber('id')->name('opportunities.status');
        Route::delete('/opportunities/{id}', [OpportunityController::class, 'destroy'])->whereNumber('id')->name('opportunities.destroy');
        Route::post('/opportunities/{id}/responses', [OpportunityController::class, 'respond'])->whereNumber('id')->name('opportunities.respond');
        Route::post('/opportunities/{id}/responses/{responseId}/decision', [OpportunityController::class, 'decide'])
            ->whereNumber(['id', 'responseId'])->name('opportunities.decide');
    });

    Route::middleware(['api.scope:deals:read', 'api.etag'])->group(function (): void {
        Route::get('/deals', [DealController::class, 'index'])->name('deals.index');
        Route::get('/deals/stats', [DealController::class, 'stats'])->name('deals.stats');
        Route::get('/deals/{id}', [DealController::class, 'show'])->whereNumber('id')->name('deals.show');
    });

    Route::middleware('api.scope:deals:write')->group(function (): void {
        Route::post('/deals', [DealController::class, 'store'])->name('deals.store');
        Route::post('/deals/{id}/stage', [DealController::class, 'stage'])->whereNumber('id')->name('deals.stage');
    });

    Route::get('/matches', [MatchController::class, 'members'])
        ->middleware(['api.scope:directory:read', 'api.etag'])->name('matches.index');
    Route::post('/matches/feedback', [MatchController::class, 'feedback'])
        ->middleware('api.scope:matches:write')->name('matches.feedback');
});
