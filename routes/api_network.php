<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Api\V1\Controllers\ConnectionController;
use Interfaces\Http\Api\V1\Controllers\DirectoryController;
use Interfaces\Http\Api\V1\Controllers\MemberProfileController;
use Interfaces\Http\Api\V1\Controllers\PlanCatalogController;
use Interfaces\Http\Api\V1\Controllers\PlanRequestController;

/*
|--------------------------------------------------------------------------
| API v1: Plans and Network (directory, profile, connections, plans)
|--------------------------------------------------------------------------
| Required from routes/api.php inside the v1 group (prefix /api/v1, names
| api.v1.*). Every route needs an API key (api.key), is rate limited by the
| key's tier (api-tier) and needs a scope; reads also carry ETags. Each action
| only builds a command or query: the rules live in src/Domain.
*/

Route::middleware(['api.key', 'throttle:api-tier', 'api.meter'])->group(function (): void {
    Route::middleware(['api.scope:directory:read', 'api.etag'])->group(function (): void {
        Route::get('/directory', [DirectoryController::class, 'index'])->name('directory.index');
        Route::get('/directory/matches', [DirectoryController::class, 'matches'])->name('directory.matches');
        Route::get('/directory/{slug}', [DirectoryController::class, 'show'])->name('directory.show');
    });

    Route::get('/profile', [MemberProfileController::class, 'show'])
        ->middleware(['api.scope:profile:read', 'api.etag'])->name('profile.show');
    Route::patch('/profile', [MemberProfileController::class, 'update'])
        ->middleware('api.scope:profile:write')->name('profile.update');

    Route::get('/connections', [ConnectionController::class, 'index'])
        ->middleware(['api.scope:connections:read', 'api.etag'])->name('connections.index');
    Route::middleware('api.scope:connections:write')->group(function (): void {
        Route::post('/connections', [ConnectionController::class, 'store'])->name('connections.store');
        Route::post('/connections/{id}/respond', [ConnectionController::class, 'respond'])->whereNumber('id')->name('connections.respond');
        Route::delete('/connections/{id}', [ConnectionController::class, 'destroy'])->whereNumber('id')->name('connections.destroy');
    });

    Route::middleware(['api.scope:plans:read', 'api.etag'])->group(function (): void {
        Route::get('/plans', [PlanCatalogController::class, 'index'])->name('plans.index');
        Route::get('/plan-requests', [PlanRequestController::class, 'index'])->name('plan-requests.index');
    });
    Route::middleware('api.scope:plans:write')->group(function (): void {
        Route::post('/plan-requests', [PlanRequestController::class, 'store'])->name('plan-requests.store');
        Route::delete('/plan-requests/{id}', [PlanRequestController::class, 'destroy'])->whereNumber('id')->name('plan-requests.destroy');
    });
});
