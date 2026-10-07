<?php

declare(strict_types=1);

use Application\Analytics\Queries\GetAnalytics;
use Illuminate\Support\Facades\Route;
use Interfaces\Http\Api\V1\Analytics\AnalyticsController;

/*
|--------------------------------------------------------------------------
| API v1: Analytics (loaded by BenefitsAnalyticsServiceProvider under /api/v1, api.v1.*)
|--------------------------------------------------------------------------
*/

Route::get('/transparency', [AnalyticsController::class, 'transparency'])
    ->middleware('throttle:60,1')->name('transparency');

Route::middleware(['api.key', 'throttle:api-tier', 'api.meter', 'api.scope:analytics:read', 'api.etag'])->group(function (): void {
    Route::get('/analytics/{section}', [AnalyticsController::class, 'show'])
        ->whereIn('section', GetAnalytics::SECTIONS)->name('analytics.show');
});
