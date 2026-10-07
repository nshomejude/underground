<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Payments\DonationController;
use Interfaces\Http\Payments\PaymentAdminController;
use Interfaces\Http\Payments\PaymentStatusController;

/*
|--------------------------------------------------------------------------
| Payments web routes (loaded by PaymentsServiceProvider inside the `web` group)
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function (): void {
    // Consumers redirect the payer here after dispatching InitiatePayment.
    Route::get('/payments/{intent}', [PaymentStatusController::class, 'show'])->name('payments.status');
    Route::get('/payments/{intent}/poll', [PaymentStatusController::class, 'poll'])
        ->middleware('throttle:60,1')->name('payments.status.poll');
    Route::get('/account/payments', [PaymentStatusController::class, 'index'])->name('account.payments');
    Route::post('/account/payments/donate', [DonationController::class, 'store'])
        ->middleware('throttle:10,1')->name('account.payments.donate');
});

Route::prefix('admin/payments')->middleware(['auth', 'admin', 'two-factor.admin', 'can:finance'])->name('admin.payments.')->group(function (): void {
    Route::get('/', [PaymentAdminController::class, 'index'])->name('index');
    Route::get('/reconciliation', [PaymentAdminController::class, 'reconciliation'])->name('reconciliation');
    Route::post('/reconciliation/{exception}/resolve', [PaymentAdminController::class, 'resolve'])->whereNumber('exception')->name('reconciliation.resolve');
    Route::get('/manual/create', [PaymentAdminController::class, 'createManual'])->name('manual.create');
    Route::post('/manual', [PaymentAdminController::class, 'storeManual'])->name('manual.store');
    Route::get('/{intent}', [PaymentAdminController::class, 'show'])->name('show');
    Route::get('/{intent}/attachment', [PaymentAdminController::class, 'attachment'])->name('attachment');
    Route::post('/{intent}/refund', [PaymentAdminController::class, 'refund'])->name('refund');
});
