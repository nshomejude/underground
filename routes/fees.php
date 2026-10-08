<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Web\Fees\AccountFeesController;
use Interfaces\Http\Web\Fees\FeesAdminController;
use Interfaces\Http\Web\Fees\PrintRequestAdminController;

/*
|--------------------------------------------------------------------------
| Fees and printing web routes (loaded by FeesServiceProvider)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->group(function (): void {
    // Registration invoices may be matched by email: a verified email is required (M4).
    Route::get('/account/registration-fee', [AccountFeesController::class, 'registration'])->middleware('verified')->name('account.registration-fee.index');
    Route::get('/account/registration-fee/{invoice}/print', [AccountFeesController::class, 'printRegistration'])->whereNumber('invoice')->middleware('verified')->name('account.registration-fee.print');
    Route::post('/account/registration-fee/{invoice}/pay', [AccountFeesController::class, 'payRegistration'])
        ->whereNumber('invoice')->middleware(['verified', 'throttle:10,60'])->name('account.registration-fee.pay');

    Route::get('/account/print-requests', [AccountFeesController::class, 'index'])->name('account.print-requests.index');
    Route::post('/account/print-requests', [AccountFeesController::class, 'store'])->middleware('throttle:10,60')->name('account.print-requests.store');
    Route::post('/account/print-requests/{printRequest}/pay', [AccountFeesController::class, 'pay'])
        ->whereNumber('printRequest')->middleware('throttle:10,60')->name('account.print-requests.pay');
    Route::post('/account/print-requests/{printRequest}/cancel', [AccountFeesController::class, 'cancel'])
        ->whereNumber('printRequest')->name('account.print-requests.cancel');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin', 'two-factor.admin'])->group(function (): void {
    Route::get('/fees', [FeesAdminController::class, 'index'])->name('fees.index');
    Route::post('/fees/tiers/{slug}', [FeesAdminController::class, 'saveTier'])->where('slug', '[a-z0-9-]{1,64}')->name('fees.tiers.update');
    Route::post('/fees/prices/{code}', [FeesAdminController::class, 'savePrice'])->where('code', '[a-z_]{1,64}')->name('fees.prices.update');
    Route::post('/fees/registration/{invoice}/waive', [FeesAdminController::class, 'waive'])->whereNumber('invoice')->name('fees.registration.waive');

    Route::get('/print-requests', [PrintRequestAdminController::class, 'index'])->name('print-requests.index');
    Route::get('/print-requests/export', [PrintRequestAdminController::class, 'export'])->name('print-requests.export');
    Route::get('/print-requests/{printRequest}/card', [PrintRequestAdminController::class, 'card'])->whereNumber('printRequest')->name('print-requests.card');
    Route::post('/print-requests/{printRequest}/status', [PrintRequestAdminController::class, 'advance'])->whereNumber('printRequest')->name('print-requests.status');
    Route::post('/print-requests/{printRequest}/refund', [PrintRequestAdminController::class, 'refund'])->whereNumber('printRequest')->name('print-requests.refund');
});
