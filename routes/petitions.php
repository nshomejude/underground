<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Interfaces\Http\Web\Petitions\PetitionAdminController;
use Interfaces\Http\Web\Petitions\PetitionController;

/*
| Petitions web pages (loaded by PetitionsServiceProvider inside the `web` group).
*/

Route::middleware('auth')->prefix('petitions')->name('petitions.')->group(function (): void {
    Route::get('/', [PetitionController::class, 'index'])->name('index');
    Route::get('/create', [PetitionController::class, 'create'])->name('create');
    Route::post('/', [PetitionController::class, 'store'])->middleware('throttle:10,1')->name('store');
    Route::get('/{slug}', [PetitionController::class, 'show'])->where('slug', '[a-z0-9-]{1,120}')->name('show');
    Route::post('/{slug}/sign', [PetitionController::class, 'sign'])->where('slug', '[a-z0-9-]{1,120}')->middleware('throttle:20,1')->name('sign');
    Route::delete('/{slug}/sign', [PetitionController::class, 'unsign'])->where('slug', '[a-z0-9-]{1,120}')->middleware('throttle:20,1')->name('unsign');
    Route::get('/{slug}/certificate', [PetitionController::class, 'certificate'])->where('slug', '[a-z0-9-]{1,120}')->middleware('throttle:30,1')->name('certificate');
    Route::get('/{slug}/participation-certificate', [PetitionController::class, 'participation'])->where('slug', '[a-z0-9-]{1,120}')->middleware('throttle:30,1')->name('participation');
    // Issuing is a state change: POST + CSRF only. The GET above serves an already-issued PDF.
    Route::post('/{slug}/participation-certificate', [PetitionController::class, 'issueParticipation'])->where('slug', '[a-z0-9-]{1,120}')->middleware('throttle:30,1')->name('participation.issue');
});

Route::prefix('admin/petitions')->middleware(['auth', 'admin', 'two-factor.admin'])->name('admin.petitions.')->group(function (): void {
    Route::get('/', [PetitionAdminController::class, 'index'])->name('index');
    Route::get('/{id}', [PetitionAdminController::class, 'show'])->whereNumber('id')->name('show');
    Route::get('/{id}/certificate', [PetitionAdminController::class, 'certificate'])->whereNumber('id')->name('certificate');
    Route::post('/{id}/moderate', [PetitionAdminController::class, 'moderate'])->whereNumber('id')->name('moderate');
    Route::post('/{id}/close', [PetitionAdminController::class, 'close'])->whereNumber('id')->name('close');
    Route::post('/{id}/deliver', [PetitionAdminController::class, 'deliver'])->whereNumber('id')->name('deliver');
    Route::post('/certificates/{certificate}/revoke', [PetitionAdminController::class, 'revokeCertificate'])->whereNumber('certificate')->name('certificates.revoke');
});
