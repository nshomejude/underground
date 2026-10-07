<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Infrastructure\Companies\Http\Web\AccountCompanyController;
use Infrastructure\Companies\Http\Web\AdminCompanyController;
use Infrastructure\Companies\Http\Web\CompanyDirectoryController;

/*
|--------------------------------------------------------------------------
| Companies web routes (loaded by CompaniesServiceProvider in the `web` group)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'member.approved'])->prefix('account/company')->name('account.company.')->group(function (): void {
    $records = 'offerings|people|branches';

    Route::get('/', [AccountCompanyController::class, 'show'])->name('show');
    Route::post('/', [AccountCompanyController::class, 'store'])->name('store');
    Route::put('/', [AccountCompanyController::class, 'update'])->name('update');
    Route::post('/logo', [AccountCompanyController::class, 'logo'])->name('logo');

    Route::post('/documents', [AccountCompanyController::class, 'storeDocument'])->name('documents.store');
    Route::get('/documents/{document}', [AccountCompanyController::class, 'downloadDocument'])->whereNumber('document')->name('documents.download');
    Route::delete('/documents/{document}', [AccountCompanyController::class, 'destroyDocument'])->whereNumber('document')->name('documents.destroy');

    Route::post('/members', [AccountCompanyController::class, 'storeMember'])->name('members.store');
    Route::delete('/members/{user}', [AccountCompanyController::class, 'destroyMember'])->whereNumber('user')->name('members.destroy');

    Route::post('/{records}', [AccountCompanyController::class, 'storeRecord'])->where('records', $records)->name('records.store');
    Route::put('/{records}/{id}', [AccountCompanyController::class, 'updateRecord'])->where('records', $records)->whereNumber('id')->name('records.update');
    Route::delete('/{records}/{id}', [AccountCompanyController::class, 'destroyRecord'])->where('records', $records)->whereNumber('id')->name('records.destroy');
});

Route::middleware(['auth', 'admin', 'two-factor.admin'])->prefix('admin/companies')->name('admin.companies.')->group(function (): void {
    Route::get('/', [AdminCompanyController::class, 'index'])->name('index');
    Route::get('/export', [AdminCompanyController::class, 'export'])->name('export');
    Route::get('/{company}', [AdminCompanyController::class, 'show'])->whereNumber('company')->name('show');
    Route::put('/{company}', [AdminCompanyController::class, 'update'])->whereNumber('company')->name('update');
    Route::post('/{company}/status', [AdminCompanyController::class, 'status'])->whereNumber('company')->name('status');
    Route::post('/documents/{document}/review', [AdminCompanyController::class, 'reviewDocument'])->whereNumber('document')->name('documents.review');
    Route::get('/documents/{document}', [AdminCompanyController::class, 'downloadDocument'])->whereNumber('document')->name('documents.download');
});

// Members' company registry (web twin of GET /api/v1/companies[/{company}]).
Route::middleware(['auth', 'member.approved'])->prefix('companies')->name('companies.')->group(function (): void {
    Route::get('/', [CompanyDirectoryController::class, 'index'])->name('index');
    Route::get('/{company}', [CompanyDirectoryController::class, 'show'])->where('company', '[A-Za-z0-9-]+')->name('show');
});
