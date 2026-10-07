<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Api\V1\Petitions\PetitionApiController;

/*
|--------------------------------------------------------------------------
| API v1: Petitions (loaded by PetitionsServiceProvider under /api/v1, api.v1.*)
|--------------------------------------------------------------------------
|   GET    /petitions                                  petitions:read
|   GET    /petitions/{id}                             petitions:read
|   GET    /petitions/{id}/certificate                 petitions:read  (PDF)
|   GET    /petitions/{id}/participation-certificate   petitions:read  (PDF)
|   POST   /petitions                                  petitions:write
|   POST   /petitions/{id}/signatures                  petitions:write
|   DELETE /petitions/{id}/signatures                  petitions:write
*/

Route::middleware(['api.key', 'throttle:api-tier', 'api.meter'])->group(function (): void {
    Route::middleware('api.scope:petitions:read')->group(function (): void {
        Route::get('/petitions', [PetitionApiController::class, 'index'])->middleware('api.etag')->name('petitions.index');
        Route::get('/petitions/{id}', [PetitionApiController::class, 'show'])->whereNumber('id')->middleware('api.etag')->name('petitions.show');
        Route::get('/petitions/{id}/certificate', [PetitionApiController::class, 'certificate'])->whereNumber('id')->name('petitions.certificate');
        Route::get('/petitions/{id}/participation-certificate', [PetitionApiController::class, 'participationCertificate'])->whereNumber('id')->name('petitions.participation-certificate');
    });

    Route::middleware('api.scope:petitions:write')->group(function (): void {
        Route::post('/petitions', [PetitionApiController::class, 'store'])->name('petitions.store');
        Route::post('/petitions/{id}/signatures', [PetitionApiController::class, 'sign'])->whereNumber('id')->name('petitions.signatures.store');
        Route::delete('/petitions/{id}/signatures', [PetitionApiController::class, 'unsign'])->whereNumber('id')->name('petitions.signatures.destroy');
    });
});
