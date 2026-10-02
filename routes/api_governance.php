<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Api\V1\Governance\MotionController;
use Interfaces\Http\Api\V1\Governance\VoteController;
use Interfaces\Http\Api\V1\Messaging\ConversationController;
use Interfaces\Http\Api\V1\Messaging\MessageController;
use Interfaces\Http\Api\V1\Support\GovernanceMessagingOperations;

/*
|--------------------------------------------------------------------------
| API v1: Messaging and Governance (required from routes/api.php inside the v1 group)
|--------------------------------------------------------------------------
| Every endpoint authenticates with an API key, needs a scope and is rate limited by the key owner's
| tier. Endpoints dispatch a command or query; the rules live in the handlers.
|
|   GET  /conversations                                     messages:read
|   GET  /conversations/{id}/messages                       messages:read   (cursor; direction=older|newer)
|   POST /conversations/{id}/messages                       messages:write
|   POST /conversations/{id}/read                           messages:write
|   POST /conversations/{id}/messages/{id}/report           messages:write
|   GET  /motions   GET /motions/{id}                       motions:read
|   POST /motions   PUT /motions/{id}                       motions:create
|   POST /motions/{id}/publish   POST /motions/{id}/cancel  motions:create
|   POST /motions/{id}/votes                                motions:vote
*/

GovernanceMessagingOperations::register();

Route::middleware(['api.key', 'throttle:api-tier'])->group(function (): void {
    Route::middleware('api.scope:messages:read')->group(function (): void {
        Route::get('/conversations', [ConversationController::class, 'index'])->middleware('api.etag')->name('conversations.index');
        Route::get('/conversations/{conversation}/messages', [MessageController::class, 'index'])
            ->whereNumber('conversation')->middleware('api.etag')->name('conversations.messages.index');
    });

    Route::middleware('api.scope:messages:write')->group(function (): void {
        Route::post('/conversations/{conversation}/messages', [MessageController::class, 'store'])
            ->whereNumber('conversation')->name('conversations.messages.store');
        Route::post('/conversations/{conversation}/read', [ConversationController::class, 'read'])
            ->whereNumber('conversation')->name('conversations.read');
        Route::post('/conversations/{conversation}/messages/{message}/report', [MessageController::class, 'report'])
            ->whereNumber(['conversation', 'message'])->name('conversations.messages.report');
    });

    Route::middleware('api.scope:motions:read')->group(function (): void {
        Route::get('/motions', [MotionController::class, 'index'])->middleware('api.etag')->name('motions.index');
        Route::get('/motions/{motion}', [MotionController::class, 'show'])->whereNumber('motion')->middleware('api.etag')->name('motions.show');
    });

    Route::middleware('api.scope:motions:create')->group(function (): void {
        Route::post('/motions', [MotionController::class, 'store'])->name('motions.store');
        Route::put('/motions/{motion}', [MotionController::class, 'update'])->whereNumber('motion')->name('motions.update');
        Route::post('/motions/{motion}/publish', [MotionController::class, 'publish'])->whereNumber('motion')->name('motions.publish');
        Route::post('/motions/{motion}/cancel', [MotionController::class, 'cancel'])->whereNumber('motion')->name('motions.cancel');
    });

    Route::post('/motions/{motion}/votes', [VoteController::class, 'store'])
        ->whereNumber('motion')->middleware('api.scope:motions:vote')->name('motions.votes.store');
});
