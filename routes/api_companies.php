<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Infrastructure\Companies\Http\Api\CompanyApiController;

/*
|--------------------------------------------------------------------------
| API v1: Companies (member company registry)
|--------------------------------------------------------------------------
| Loaded by CompaniesServiceProvider under prefix api/v1, names api.v1.*,
| middleware group `api`.
*/

Route::middleware(['api.key', 'throttle:api-tier', 'api.meter'])->group(function (): void {
    $records = 'products|people|branches';

    Route::middleware(['api.scope:companies:read', 'api.etag'])->group(function () use ($records): void {
        Route::get('/companies', [CompanyApiController::class, 'index'])->name('companies.index');
        Route::get('/companies/me', [CompanyApiController::class, 'me'])->name('companies.me');
        Route::get('/companies/{company}', [CompanyApiController::class, 'show'])
            ->where('company', '[A-Za-z0-9-]+')->name('companies.show');
        Route::get('/companies/{company}/{records}', [CompanyApiController::class, 'records'])
            ->where(['company' => '[A-Za-z0-9-]+', 'records' => $records])->name('companies.records');
    });

    Route::middleware('api.scope:companies:write')->group(function () use ($records): void {
        Route::post('/companies', [CompanyApiController::class, 'store'])->name('companies.store');
        Route::patch('/companies/me', [CompanyApiController::class, 'update'])->name('companies.update');
        Route::post('/companies/me/{records}', [CompanyApiController::class, 'storeRecord'])
            ->where('records', $records)->name('companies.records.store');
        Route::patch('/companies/me/{records}/{id}', [CompanyApiController::class, 'updateRecord'])
            ->where('records', $records)->whereNumber('id')->name('companies.records.update');
        Route::delete('/companies/me/{records}/{id}', [CompanyApiController::class, 'destroyRecord'])
            ->where('records', $records)->whereNumber('id')->name('companies.records.destroy');
    });
});
