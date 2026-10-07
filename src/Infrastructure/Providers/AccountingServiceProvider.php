<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use Application\Accounting\Services\FinanceGate;
use Domain\Accounting\Posting\PostingRules;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Listeners\Accounting\PostLedgerEntryFromEvent;
use Interfaces\Http\Api\V1\Accounting\OpenApiOperations;
use Interfaces\Http\Api\V1\Accounting\RequireFinanceScope;
use Shared\Api\OpenApi\Registry;
use Shared\Events\OutboxEventPublished;

/**
 * Accounting context (agent 10): ledger, automatic posting from outbox events,
 * finance pages (/admin/finance) and API (/api/v1/accounting).
 */
final class AccountingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PostingRules::class, static fn (): PostingRules => new PostingRules(
            (array) config('accounting.providers'),
            (string) config('accounting.currency', 'XAF'),
        ));
    }

    public function boot(): void
    {
        FinanceGate::define();

        Event::listen(OutboxEventPublished::class, PostLedgerEntryFromEvent::class);

        $this->app['router']->aliasMiddleware('accounting.key', RequireFinanceScope::class);

        // Staff-only scopes: kept out of the member catalogue (api.scopes / tier_scopes, which the
        // top member tier receives in full) and out of member webhooks. Checked by accounting.key.
        config(['api.staff_scopes' => (array) config('api.staff_scopes', []) + [
            'accounting:read' => 'Read the ledger, reports and exports (finance staff only)',
            'accounting:write' => 'Post entries, close periods, import statements, set budgets (finance staff only)',
        ]]);
        config(['admin.nav' => array_merge((array) config('admin.nav', []), [
            ['label' => 'Finance', 'route' => 'admin.finance.dashboard', 'can' => 'finance'],
        ])]);

        $this->app->make(Registry::class)->add(...OpenApiOperations::all());

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/finance.php'));
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(base_path('routes/api_accounting.php'));
        }
    }
}
