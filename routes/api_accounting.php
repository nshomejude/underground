<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Api\V1\Accounting\AccountingController;

/*
|--------------------------------------------------------------------------
| API v1: Accounting (finance staff only)
|--------------------------------------------------------------------------
| Loaded by AccountingServiceProvider under prefix api/v1, names api.v1.*.
| Staff keys (accounting.key) need accounting:read / accounting:write AND an
| owner passing the `finance` gate. Not metered against member quotas.
*/

Route::middleware('throttle:api-tier')->prefix('accounting')->name('accounting.')->group(function (): void {
    Route::middleware(['accounting.key:accounting:read', 'api.etag'])->group(function (): void {
        Route::get('/entries/{id}', [AccountingController::class, 'showEntry'])->whereNumber('id')->name('entries.show');
        Route::get('/reports/{report}', [AccountingController::class, 'report'])->name('reports.show');
        Route::get('/exports/sage', [AccountingController::class, 'sageExport'])->name('exports.sage');
        Route::get('/{resource}', [AccountingController::class, 'index'])
            ->whereIn('resource', ['entries', 'accounts', 'documents', 'statement-lines', 'budgets', 'periods', 'audit'])->name('index');
    });

    Route::middleware('accounting.key:accounting:write')->group(function (): void {
        Route::post('/entries', [AccountingController::class, 'storeEntry'])->name('entries.store');
        Route::post('/entries/{id}/reverse', [AccountingController::class, 'reverse'])->whereNumber('id')->name('entries.reverse');
        Route::post('/periods/close', [AccountingController::class, 'closePeriod'])->name('periods.close');
        Route::post('/statements', [AccountingController::class, 'importStatement'])->name('statements.import');
        Route::post('/statements/reconcile', [AccountingController::class, 'reconcile'])->name('statements.reconcile');
        Route::put('/budgets', [AccountingController::class, 'setBudget'])->name('budgets.set');
        Route::put('/accounts', [AccountingController::class, 'saveAccount'])->name('accounts.save');
    });
});
