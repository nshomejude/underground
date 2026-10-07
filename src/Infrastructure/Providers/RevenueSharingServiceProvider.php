<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use App\Models\User;
use Application\RevenueSharing\Services\RevenueShareAccess;
use Domain\RevenueSharing\RevenueLedger;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Listeners\RevenueSharing\AllocateRevenueFromPayment;
use Infrastructure\RevenueSharing\AccountingRevenueLedger;
use Interfaces\Http\Api\V1\RevenueSharing\OpenApiOperations;
use Interfaces\Http\Api\V1\RevenueSharing\RequireRevenueShareScope;
use Shared\Api\OpenApi\Registry;
use Shared\Events\OutboxEventPublished;

/**
 * Revenue sharing (FECAPME / Opesware): allocation of every payment by purpose,
 * settlements to the operator, ledger postings, admin pages
 * (/admin/finance/revenue-share), operator view (/operator/revenue-share) and
 * API (/api/v1/revenue-share).
 */
final class RevenueSharingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RevenueLedger::class, AccountingRevenueLedger::class);
    }

    public function boot(): void
    {
        // Logical accounts for the split postings, per chart (TO BE CONFIRMED BY THE ACCOUNTANT).
        foreach ((array) config('revenue_share.accounts') as $chart => $accounts) {
            config(["accounting.map.{$chart}" => (array) config("accounting.map.{$chart}", []) + array_map(static fn (array $a): string => $a[0], $accounts)]);
        }

        Event::listen(OutboxEventPublished::class, AllocateRevenueFromPayment::class);

        Gate::define('revenue-share.operator', static fn (User $user): bool => RevenueShareAccess::operatorBeneficiary($user->id) !== null);

        $this->app['router']->aliasMiddleware('revenue_share.key', RequireRevenueShareScope::class);

        // Staff / operator scopes, outside the member catalogue (like accounting:*).
        config(['api.staff_scopes' => (array) config('api.staff_scopes', []) + [
            'revenue_share:read' => 'Read the FECAPME / operator revenue split, allocations and settlements (finance staff, operator)',
            'revenue_share:write' => 'Record settlements to the operator (finance staff only)',
        ]]);
        config(['admin.nav' => array_merge((array) config('admin.nav', []), [
            ['label' => 'Partage des revenus', 'route' => 'admin.finance.revenue-share.index', 'can' => 'finance'],
        ])]);

        $this->app->make(Registry::class)->add(...OpenApiOperations::all());

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/revenue_share.php'));
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(base_path('routes/api_revenue_share.php'));
        }
    }
}
