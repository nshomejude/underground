<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Proposals\Api\ProposalApiController;

/*
|--------------------------------------------------------------------------
| API v1: member proposals (loaded by ProposalsServiceProvider under api/v1, name api.v1.)
|--------------------------------------------------------------------------
|   GET    /proposals                                   proposals:read  (cursor; status, category, sector, q, mine, supported)
|   GET    /proposals/{id}                              proposals:read
|   GET    /proposals/{id}/comments                     proposals:read  (cursor, oldest first)
|   POST   /proposals   PUT /proposals/{id}             proposals:write
|   POST   /proposals/{id}/submit                       proposals:write
|   POST   /proposals/{id}/support  DELETE .../support  proposals:write
|   POST   /proposals/{id}/comments                     proposals:write
|   POST   /proposals/{id}/comments/{comment}/report    proposals:write
*/

Route::middleware(['api.key', 'throttle:api-tier', 'api.meter'])->group(function (): void {
    Route::middleware('api.scope:proposals:read')->group(function (): void {
        Route::get('/proposals', [ProposalApiController::class, 'index'])->middleware('api.etag')->name('proposals.index');
        Route::get('/proposals/{proposal}', [ProposalApiController::class, 'show'])->whereNumber('proposal')->middleware('api.etag')->name('proposals.show');
        Route::get('/proposals/{proposal}/comments', [ProposalApiController::class, 'comments'])->whereNumber('proposal')->middleware('api.etag')->name('proposals.comments.index');
    });

    Route::middleware('api.scope:proposals:write')->group(function (): void {
        Route::post('/proposals', [ProposalApiController::class, 'store'])->name('proposals.store');
        Route::put('/proposals/{proposal}', [ProposalApiController::class, 'update'])->whereNumber('proposal')->name('proposals.update');
        Route::post('/proposals/{proposal}/submit', [ProposalApiController::class, 'submit'])->whereNumber('proposal')->name('proposals.submit');
        Route::post('/proposals/{proposal}/support', [ProposalApiController::class, 'support'])->whereNumber('proposal')->name('proposals.support');
        Route::delete('/proposals/{proposal}/support', [ProposalApiController::class, 'withdrawSupport'])->whereNumber('proposal')->name('proposals.support.destroy');
        Route::post('/proposals/{proposal}/comments', [ProposalApiController::class, 'comment'])->whereNumber('proposal')->name('proposals.comments.store');
        Route::post('/proposals/{proposal}/comments/{comment}/report', [ProposalApiController::class, 'report'])->whereNumber(['proposal', 'comment'])->name('proposals.comments.report');
    });
});
