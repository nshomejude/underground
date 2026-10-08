<?php

declare(strict_types=1);

use App\Http\Controllers\AccountDuesController;
use App\Http\Controllers\Admin\DuesAdminController;
use App\Http\Controllers\PlanCheckoutController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Dues and plan checkout web routes (loaded by DuesServiceProvider)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->group(function (): void {
    Route::get('/account/dues', [AccountDuesController::class, 'index'])->name('account.dues.index');
    Route::get('/account/dues/{invoice}/print', [AccountDuesController::class, 'print'])->whereNumber('invoice')->name('account.dues.print');
    Route::post('/account/dues/{invoice}/pay', [AccountDuesController::class, 'pay'])
        ->whereNumber('invoice')->middleware('throttle:10,60')->name('account.dues.pay');

    Route::middleware(['member.approved'])->group(function (): void {
        Route::get('/account/plans/{plan}/checkout', [PlanCheckoutController::class, 'show'])->whereNumber('plan')->name('plans.checkout');
        Route::post('/account/plans/{plan}/checkout', [PlanCheckoutController::class, 'store'])
            ->whereNumber('plan')->middleware('throttle:10,60')->name('plans.checkout.store');
    });
});

Route::prefix('admin/dues')->name('admin.dues.')->middleware(['auth', 'admin', 'two-factor.admin'])->group(function (): void {
    Route::get('/', [DuesAdminController::class, 'index'])->name('index');
    Route::get('/export', [DuesAdminController::class, 'export'])->name('export');
    Route::post('/issue', [DuesAdminController::class, 'issue'])->name('issue');
    Route::post('/invoices/{invoice}/waive', [DuesAdminController::class, 'waive'])->whereNumber('invoice')->name('waive');

    Route::get('/schedules', [DuesAdminController::class, 'schedules'])->name('schedules.index');
    Route::post('/schedules', [DuesAdminController::class, 'storeSchedule'])->name('schedules.store');
    Route::put('/schedules/{schedule}', [DuesAdminController::class, 'updateSchedule'])->whereNumber('schedule')->name('schedules.update');
    Route::delete('/schedules/{schedule}', [DuesAdminController::class, 'destroySchedule'])->whereNumber('schedule')->name('schedules.destroy');
});
