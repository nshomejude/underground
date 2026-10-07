<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Accounting\FinanceController;

/*
|--------------------------------------------------------------------------
| Admin finance pages (/admin/finance/*)
|--------------------------------------------------------------------------
| Loaded by AccountingServiceProvider inside the `web` group. Admin + 2FA +
| the `finance` gate. Every action goes through the command / query bus.
*/

Route::prefix('admin/finance')->middleware(['auth', 'admin', 'two-factor.admin', 'can:finance'])->name('admin.finance.')->group(function (): void {
    Route::get('/', [FinanceController::class, 'dashboard'])->name('dashboard');
    Route::get('/entries/create', [FinanceController::class, 'createEntry'])->name('entries.create');
    Route::post('/entries', [FinanceController::class, 'storeEntry'])->name('entries.store');
    Route::get('/entries/{id}', [FinanceController::class, 'showEntry'])->whereNumber('id')->name('entries.show');
    Route::post('/entries/{id}/reverse', [FinanceController::class, 'reverse'])->whereNumber('id')->name('entries.reverse');
    Route::post('/periods/close', [FinanceController::class, 'closePeriod'])->name('periods.close');
    Route::post('/statements', [FinanceController::class, 'importStatement'])->name('statements.import');
    Route::post('/statements/reconcile', [FinanceController::class, 'reconcile'])->name('statements.reconcile');
    Route::post('/budgets', [FinanceController::class, 'setBudget'])->name('budgets.set');
    Route::post('/accounts', [FinanceController::class, 'saveAccount'])->name('accounts.save');
    Route::get('/documents/{id}', [FinanceController::class, 'showDocument'])->whereNumber('id')->name('documents.show');
    Route::get('/reports/{report}', [FinanceController::class, 'report'])->name('reports.show');
    Route::get('/exports/sage', [FinanceController::class, 'sageExport'])->name('exports.sage');
    Route::get('/{resource}', [FinanceController::class, 'index'])
        ->whereIn('resource', ['entries', 'accounts', 'documents', 'statement-lines', 'budgets', 'periods', 'audit'])->name('index');
});
