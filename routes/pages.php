<?php

declare(strict_types=1);

use App\Http\Controllers\InstitutionalPagesController;
use Illuminate\Support\Facades\Route;

/*
| Public institutional pages (design agent 3), loaded by InstitutionalPagesServiceProvider.
| French slugs match the mega-menu; the About hub stays at /about (route "about").
*/

Route::redirect('/a-propos', '/about');
Route::get('/gouvernance', [InstitutionalPagesController::class, 'governance'])->name('pages.governance');
Route::get('/organisation-territoriale', [InstitutionalPagesController::class, 'regions'])->name('pages.regions');
Route::get('/documents-officiels', [InstitutionalPagesController::class, 'documents'])->name('pages.documents');
Route::get('/faq', [InstitutionalPagesController::class, 'faq'])->name('pages.faq');
