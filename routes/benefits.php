<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Web\Benefits\BenefitAdminController;
use Interfaces\Http\Web\Benefits\MemberBenefitsController;
use Interfaces\Http\Web\Benefits\PartnerRedeemController;

/*
|--------------------------------------------------------------------------
| Benefits web routes (loaded by BenefitsServiceProvider in the web group)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'member.approved'])->group(function (): void {
    Route::get('/benefits', [MemberBenefitsController::class, 'index'])->name('benefits.index');
    Route::get('/benefits/{slug}', [MemberBenefitsController::class, 'show'])->name('benefits.show');
    Route::post('/benefits/{slug}/claim', [MemberBenefitsController::class, 'claim'])->middleware('throttle:20,1')->name('benefits.claim');
    Route::get('/account/benefits', [MemberBenefitsController::class, 'account'])->name('account.benefits');
});

// Benefit partner operators redeem members' vouchers at the counter.
Route::middleware(['auth', 'can:benefits.partner'])->prefix('partner/vouchers')->name('partner.vouchers.')->group(function (): void {
    Route::get('/redeem', [PartnerRedeemController::class, 'create'])->name('redeem');
    Route::post('/redeem', [PartnerRedeemController::class, 'store'])->middleware('throttle:60,1')->name('redeem.store');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin', 'two-factor.admin'])->group(function (): void {
    Route::get('/benefits', [BenefitAdminController::class, 'index'])->name('benefits.index');
    Route::get('/benefits/create', [BenefitAdminController::class, 'create'])->name('benefits.create');
    Route::post('/benefits', [BenefitAdminController::class, 'store'])->name('benefits.store');
    Route::get('/benefits/report', [BenefitAdminController::class, 'report'])->name('benefits.report');
    Route::get('/benefits/redeem', [BenefitAdminController::class, 'redeemForm'])->name('benefits.redeem');
    Route::post('/benefits/redeem', [BenefitAdminController::class, 'redeem'])->middleware('throttle:60,1')->name('benefits.redeem.store');
    Route::get('/benefits/{benefit}/edit', [BenefitAdminController::class, 'edit'])->whereNumber('benefit')->name('benefits.edit');
    Route::put('/benefits/{benefit}', [BenefitAdminController::class, 'update'])->whereNumber('benefit')->name('benefits.update');
    Route::post('/benefits/{benefit}/status', [BenefitAdminController::class, 'status'])->whereNumber('benefit')->name('benefits.status');

    Route::get('/benefit-partners', [BenefitAdminController::class, 'partnerIndex'])->name('benefit-partners.index');
    Route::get('/benefit-partners/create', [BenefitAdminController::class, 'partnerCreate'])->name('benefit-partners.create');
    Route::post('/benefit-partners', [BenefitAdminController::class, 'partnerStore'])->name('benefit-partners.store');
    Route::get('/benefit-partners/{partner}/edit', [BenefitAdminController::class, 'partnerEdit'])->whereNumber('partner')->name('benefit-partners.edit');
    Route::put('/benefit-partners/{partner}', [BenefitAdminController::class, 'partnerUpdate'])->whereNumber('partner')->name('benefit-partners.update');
});
