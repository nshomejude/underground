<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Api\V1\Controllers\VerificationStatusController;

/*
|--------------------------------------------------------------------------
| Verification API (required from routes/api.php inside the v1 group)
|--------------------------------------------------------------------------
| Status only. Documents are uploaded in the member area and reviewed manually.
*/

Route::middleware(['api.key', 'throttle:api-tier', 'api.meter', 'api.scope:verification:read', 'api.etag'])
    ->prefix('verification')->name('verification.')->group(function (): void {
        Route::get('/status', [VerificationStatusController::class, 'show'])->name('status');
    });
