<?php

declare(strict_types=1);

namespace Infrastructure\Companies;

use Domain\Shared\Contracts\CurrentCompany;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Companies\Console\BackfillCompanies;
use Infrastructure\Companies\Http\Api\OpenApiOperations;
use Shared\Api\OpenApi\Registry;

/**
 * Companies context (ERP agent 3): binds CurrentCompany, loads the web and API routes,
 * registers scopes, webhook events, OpenAPI operations and the backfill command.
 */
final class CompaniesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(base_path('config/companies.php'), 'companies');
        $this->app->bind(CurrentCompany::class, MembershipCurrentCompany::class);
        $this->app->singleton(CompanyDocumentVault::class);
    }

    public function boot(): void
    {
        config(['api.scopes' => (array) config('api.scopes') + [
            'companies:read' => 'Search member companies and read your company',
            'companies:write' => 'Register and update your company, its catalogue, people and branches',
        ]]);
        config(['api.tier_scopes.1' => array_values(array_unique(array_merge((array) config('api.tier_scopes.1', []), ['companies:read', 'companies:write'])))]);
        config(['api.webhooks.events' => (array) config('api.webhooks.events') + [
            'companies.company.registered.v1' => 'companies:read',
            'companies.company.updated.v1' => 'companies:read',
        ]]);

        $registry = $this->app->make(Registry::class);
        $registry->schema('Company', OpenApiOperations::companySchema());
        $registry->add(...OpenApiOperations::all());

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/companies.php'));
            Route::prefix('api/v1')->name('api.v1.')->middleware('api')->group(base_path('routes/api_companies.php'));
        }

        if ($this->app->runningInConsole()) {
            $this->commands([BackfillCompanies::class]);
        }
    }
}
