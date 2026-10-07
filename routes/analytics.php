<?php

declare(strict_types=1);

use Application\Analytics\Queries\GetAnalytics;
use Illuminate\Support\Facades\Route;
use Interfaces\Http\Web\Analytics\AnalyticsWebController;

/*
|--------------------------------------------------------------------------
| Analytics web routes (loaded by BenefitsAnalyticsServiceProvider in the web group)
|--------------------------------------------------------------------------
*/

Route::get('/transparency', [AnalyticsWebController::class, 'transparency'])->name('transparency');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin', 'two-factor.admin'])->group(function (): void {
    Route::get('/analytics', [AnalyticsWebController::class, 'index'])->name('analytics.index');
    Route::get('/analytics/export/{section}.csv', [AnalyticsWebController::class, 'export'])
        ->whereIn('section', GetAnalytics::SECTIONS)->middleware('throttle:30,1')->name('analytics.export');
});
