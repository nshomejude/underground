<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Infrastructure\Investment\Http\Web\AccountFinancialsController;
use Infrastructure\Investment\Http\Web\AccountInvestmentController;
use Infrastructure\Investment\Http\Web\AdminFinancialsController;
use Infrastructure\Investment\Http\Web\AdminInvestmentController;
use Infrastructure\Investment\Http\Web\InvestorController;

/*
|--------------------------------------------------------------------------
| Investment web routes (loaded by InvestmentServiceProvider in the `web` group)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'member.approved'])->prefix('account/company')->name('account.company.')->group(function (): void {
    Route::get('/investment', [AccountInvestmentController::class, 'index'])->name('investment');
    Route::post('/investment', [AccountInvestmentController::class, 'store'])->name('investment.store');
    Route::get('/investment/{opportunity}', [AccountInvestmentController::class, 'edit'])->whereNumber('opportunity')->name('investment.edit');
    Route::put('/investment/{opportunity}', [AccountInvestmentController::class, 'update'])->whereNumber('opportunity')->name('investment.update');
    Route::post('/investment/{opportunity}/publish', [AccountInvestmentController::class, 'publish'])->whereNumber('opportunity')->name('investment.publish');
    Route::post('/investment/{opportunity}/close', [AccountInvestmentController::class, 'close'])->whereNumber('opportunity')->name('investment.close');
    Route::post('/investment/{opportunity}/documents', [AccountInvestmentController::class, 'upload'])->whereNumber('opportunity')->name('investment.documents.store');
    Route::post('/investment/documents/{document}/staff-visibility', [AccountInvestmentController::class, 'staffVisibility'])->whereNumber('document')->name('investment.documents.staff-visibility');
    Route::post('/investment/interests/{interest}/decision', [AccountInvestmentController::class, 'decide'])->whereNumber('interest')->name('investment.interests.decide');

    Route::get('/financials', [AccountFinancialsController::class, 'index'])->name('financials');
    Route::post('/financials', [AccountFinancialsController::class, 'save'])->name('financials.save');
    Route::post('/financials/{year}/submit', [AccountFinancialsController::class, 'submit'])->whereNumber('year')->name('financials.submit');
    Route::delete('/financials/{year}', [AccountFinancialsController::class, 'destroy'])->whereNumber('year')->name('financials.destroy');
    Route::get('/financials/{year}/attachment', [AccountFinancialsController::class, 'attachment'])->whereNumber('year')->name('financials.attachment');
});

Route::middleware('auth')->prefix('investments')->name('investments.')->group(function (): void {
    Route::get('/', [InvestorController::class, 'index'])->name('index');
    Route::post('/apply', [InvestorController::class, 'apply'])->name('apply');
    Route::get('/{opportunity}', [InvestorController::class, 'show'])->whereNumber('opportunity')->name('show');
    Route::post('/{opportunity}/interest', [InvestorController::class, 'interest'])->whereNumber('opportunity')->name('interest');
    Route::post('/{opportunity}/follow', [InvestorController::class, 'follow'])->whereNumber('opportunity')->name('follow');
    Route::get('/{opportunity}/documents/{document}', [InvestorController::class, 'document'])->whereNumber(['opportunity', 'document'])->name('documents.show');
});

Route::middleware(['auth', 'admin', 'two-factor.admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/investments', [AdminInvestmentController::class, 'index'])->name('investments.index');
    Route::post('/investments/{opportunity}/moderate', [AdminInvestmentController::class, 'moderate'])->whereNumber('opportunity')->name('investments.moderate');
    Route::post('/investments/investors/{user}/review', [AdminInvestmentController::class, 'reviewInvestor'])->whereNumber('user')->name('investments.investors.review');

    Route::middleware('can:finance')->group(function (): void {
        Route::get('/financials', [AdminFinancialsController::class, 'index'])->name('financials.index');
        Route::get('/financials/export', [AdminFinancialsController::class, 'export'])->name('financials.export');
        Route::post('/financials/{report}/review', [AdminFinancialsController::class, 'review'])->whereNumber('report')->name('financials.review');
        Route::get('/financials/{report}/attachment', [AdminFinancialsController::class, 'attachment'])->whereNumber('report')->name('financials.attachment');
    });
});
