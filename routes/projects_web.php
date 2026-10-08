<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Projects\ProgrammeFileAdminController;
use Interfaces\Http\Projects\ProgrammeFileController;
use Interfaces\Http\Projects\ProjectPageController;
use Interfaces\Http\Projects\ProjectTransparencyAdminController as Admin;

/*
|--------------------------------------------------------------------------
| Projects transparency web routes (loaded by ProjectsServiceProvider)
|--------------------------------------------------------------------------
| /projects (the content cards) stays in routes/web.php.
*/

Route::middleware('web')->group(function (): void {
    Route::get('/projects/expenses/{expense}/receipt', [ProjectPageController::class, 'receipt'])
        ->whereNumber('expense')->name('projects.expenses.receipt');
    Route::get('/projects/{slug}', [ProjectPageController::class, 'show'])->name('projects.show');
    Route::get('/projects/{slug}/files/{file}', [ProgrammeFileController::class, 'show'])
        ->whereNumber('file')->middleware('throttle:60,1')->name('projects.files.show');
    Route::get('/projects/{slug}/contribute', [ProjectPageController::class, 'contribute'])->name('projects.contribute');
    Route::post('/projects/{slug}/contribute', [ProjectPageController::class, 'storeContribution'])
        ->middleware(['throttle:10,1', 'throttle:project-guest-contribution'])->name('projects.contribute.store');

    Route::prefix('admin/projects/{project}')->middleware(['auth', 'admin', 'two-factor.admin'])
        ->name('admin.projects.transparency.')->group(function (): void {
            Route::get('/transparency', [Admin::class, 'show'])->name('show');
            Route::post('/funding', [Admin::class, 'funding'])->name('funding');
            Route::post('/programme', [Admin::class, 'programme'])->name('programme');
            Route::post('/status', [Admin::class, 'status'])->name('status');
            Route::post('/kpis', [Admin::class, 'defineKpi'])->name('kpis');
            Route::post('/kpis/{kpi}/readings', [Admin::class, 'kpiReading'])->whereNumber('kpi')->name('kpi-readings');
            Route::post('/beneficiaries', [Admin::class, 'beneficiaries'])->name('beneficiaries');
            Route::post('/named-beneficiaries', [Admin::class, 'namedBeneficiary'])->name('named-beneficiaries');
            Route::post('/milestones', [Admin::class, 'milestone'])->name('milestones');
            Route::post('/milestones/{milestone}/complete', [Admin::class, 'completeMilestone'])->whereNumber('milestone')->name('milestones.complete');
            Route::post('/updates', [Admin::class, 'publishUpdate'])->name('updates');
            Route::post('/expenses', [Admin::class, 'recordExpense'])->name('expenses');
            Route::post('/expenses/{expense}/approve', [Admin::class, 'approveExpense'])->whereNumber('expense')->name('expenses.approve');
            Route::post('/contributions', [Admin::class, 'manualContribution'])->name('contributions');
            Route::post('/programme-files', [ProgrammeFileAdminController::class, 'store'])->name('files.store');
            Route::delete('/programme-files/{file}', [ProgrammeFileAdminController::class, 'destroy'])->whereNumber('file')->name('files.destroy');
        });
});
