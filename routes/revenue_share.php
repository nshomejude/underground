<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\RevenueSharing\OperatorRevenueShareController;
use Interfaces\Http\RevenueSharing\RevenueShareAdminController;

/*
|--------------------------------------------------------------------------
| Revenue sharing pages
|--------------------------------------------------------------------------
| Loaded by RevenueSharingServiceProvider inside the `web` group.
|  - /admin/finance/revenue-share: admin + 2FA + `finance` gate.
|  - /operator/revenue-share: operator users (Opesware), read-only aggregates
|    and their own statement.
*/

Route::prefix('admin/finance/revenue-share')->middleware(['auth', 'admin', 'two-factor.admin', 'can:finance'])
    ->name('admin.finance.revenue-share.')->group(function (): void {
        Route::get('/', [RevenueShareAdminController::class, 'index'])->name('index');
        Route::get('/allocations.csv', [RevenueShareAdminController::class, 'exportAllocations'])->name('allocations.csv');
        Route::get('/rules', [RevenueShareAdminController::class, 'rules'])->name('rules');
        Route::post('/rules', [RevenueShareAdminController::class, 'storeRule'])->name('rules.store');
        Route::post('/settlements', [RevenueShareAdminController::class, 'storeSettlement'])->name('settlements.store');
        Route::get('/settlements/{id}/proof', [RevenueShareAdminController::class, 'proof'])->whereNumber('id')->name('settlements.proof');
        Route::get('/statements/{beneficiary}', [RevenueShareAdminController::class, 'statement'])->where('beneficiary', '[a-z0-9_]{1,40}')->name('statement');
    });

Route::prefix('operator/revenue-share')->middleware(['auth', 'can:revenue-share.operator'])
    ->name('operator.revenue-share.')->group(function (): void {
        Route::get('/', [OperatorRevenueShareController::class, 'index'])->name('index');
        Route::get('/statement', [OperatorRevenueShareController::class, 'statement'])->name('statement');
        Route::get('/settlements/{id}/proof', [OperatorRevenueShareController::class, 'proof'])->whereNumber('id')->name('settlements.proof');
    });
