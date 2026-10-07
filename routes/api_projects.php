<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Projects\ProjectAdminApiController;
use Interfaces\Http\Projects\ProjectApiController;

/*
|--------------------------------------------------------------------------
| API v1: Projects transparency (loaded by ProjectsServiceProvider)
|--------------------------------------------------------------------------
| {project} on reads is the numeric id or the slug; writes take the id.
*/

Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(function (): void {
    // Staff writes: a staff key (projects:write, admin + 2FA at request time). Handlers check again.
    Route::middleware(['api.staff:projects:write', 'throttle:api-tier'])->name('projects.admin.')->group(function (): void {
        Route::patch('/projects/{id}/funding', [ProjectAdminApiController::class, 'funding'])->whereNumber('id')->name('funding');
        Route::post('/projects/{id}/status', [ProjectAdminApiController::class, 'status'])->whereNumber('id')->name('status');
        Route::post('/projects/{id}/updates', [ProjectAdminApiController::class, 'publishUpdate'])->whereNumber('id')->name('updates');
        Route::post('/projects/{id}/expenses', [ProjectAdminApiController::class, 'recordExpense'])->whereNumber('id')->name('expenses');
        Route::post('/projects/{id}/kpis', [ProjectAdminApiController::class, 'defineKpi'])->whereNumber('id')->name('kpis');
        Route::post('/projects/{id}/kpis/{kpi}/readings', [ProjectAdminApiController::class, 'kpiReading'])->whereNumber(['id', 'kpi'])->name('kpi-readings');
        Route::put('/projects/{id}/beneficiaries', [ProjectAdminApiController::class, 'beneficiaries'])->whereNumber('id')->name('beneficiaries');
    });

    Route::middleware(['api.key', 'throttle:api-tier', 'api.meter'])->group(function (): void {
        Route::middleware(['api.scope:projects:read', 'api.etag'])->name('projects.')->group(function (): void {
            Route::get('/projects', [ProjectApiController::class, 'index'])->name('index');
            Route::get('/projects/{project}', [ProjectApiController::class, 'show'])->name('show');
            Route::get('/projects/{project}/updates', [ProjectApiController::class, 'updates'])->name('updates');
            Route::get('/projects/{project}/contributions', [ProjectApiController::class, 'contributions'])->name('contributions');
            Route::get('/projects/{project}/expenses', [ProjectApiController::class, 'expenses'])->name('expenses');
            Route::get('/projects/{project}/beneficiaries', [ProjectApiController::class, 'beneficiaries'])->name('beneficiaries');
        });

        Route::post('/projects/{id}/contributions', [ProjectApiController::class, 'contribute'])
            ->whereNumber('id')->middleware('api.scope:projects:contribute')->name('projects.contribute');

    });
});
