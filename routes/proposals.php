<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Proposals\ProposalAdminController;
use Interfaces\Http\Proposals\ProposalController;

/*
|--------------------------------------------------------------------------
| Member proposals (loaded by ProposalsServiceProvider in the web group)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'member.approved'])->prefix('proposals')->name('proposals.')->group(function (): void {
    Route::get('/', [ProposalController::class, 'index'])->name('index');
    Route::get('/create', [ProposalController::class, 'create'])->name('create');
    Route::post('/', [ProposalController::class, 'store'])->middleware('throttle:20,1')->name('store');
    Route::get('/{proposal}', [ProposalController::class, 'show'])->whereNumber('proposal')->name('show');
    Route::get('/{proposal}/edit', [ProposalController::class, 'edit'])->whereNumber('proposal')->name('edit');
    Route::put('/{proposal}', [ProposalController::class, 'update'])->whereNumber('proposal')->middleware('throttle:20,1')->name('update');
    Route::post('/{proposal}/submit', [ProposalController::class, 'submit'])->whereNumber('proposal')->middleware('throttle:20,1')->name('submit');
    Route::post('/{proposal}/support', [ProposalController::class, 'support'])->whereNumber('proposal')->middleware('throttle:30,1')->name('support');
    Route::delete('/{proposal}/support', [ProposalController::class, 'withdrawSupport'])->whereNumber('proposal')->middleware('throttle:30,1')->name('support.destroy');
    Route::post('/{proposal}/comments', [ProposalController::class, 'comment'])->whereNumber('proposal')->middleware('throttle:30,1')->name('comments.store');
    Route::post('/{proposal}/comments/{comment}/report', [ProposalController::class, 'report'])->whereNumber(['proposal', 'comment'])->middleware('throttle:30,1')->name('comments.report');
});

Route::prefix('admin/proposals')->name('admin.proposals.')->middleware(['auth', 'admin', 'two-factor.admin'])->group(function (): void {
    Route::get('/', [ProposalAdminController::class, 'index'])->name('index');
    Route::get('/{proposal}', [ProposalAdminController::class, 'show'])->whereNumber('proposal')->name('show');
    Route::post('/{proposal}/review', [ProposalAdminController::class, 'review'])->whereNumber('proposal')->name('review');
    Route::post('/{proposal}/promote', [ProposalAdminController::class, 'promote'])->whereNumber('proposal')->name('promote');
    Route::post('/{proposal}/comments/{comment}/moderate', [ProposalAdminController::class, 'moderate'])->whereNumber(['proposal', 'comment'])->name('comments.moderate');
});
