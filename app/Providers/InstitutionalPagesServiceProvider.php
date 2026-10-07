<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Loads routes/pages.php: the public institutional pages (governance, regions,
 * official documents, FAQ) added by the design rebuild.
 */
final class InstitutionalPagesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware('web')->group(base_path('routes/pages.php'));
    }
}
