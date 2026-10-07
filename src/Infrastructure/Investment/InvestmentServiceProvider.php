<?php

declare(strict_types=1);

namespace Infrastructure\Investment;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Investment\Console\SendFinancialReminders;
use Infrastructure\Investment\Http\Api\InvestmentOpenApi;
use Shared\Api\OpenApi\Registry;

/**
 * Investment context (ERP agent 11): funding rounds and data rooms, verified investors, annual company
 * financials and growth analytics. Registers routes, scopes, webhook events, OpenAPI operations, the
 * yearly reminder schedule and the admin nav entries.
 */
final class InvestmentServiceProvider extends ServiceProvider
{
    public const SCOPES = [
        'investment:read' => 'Browse funding rounds, read interests and data-room documents you may see',
        'investment:write' => 'Create and publish your company funding rounds, express interest and decide access requests',
        'financials:read' => 'Read your company annual financial reports and (staff/partners) growth analytics',
        'financials:write' => 'Create, correct and submit your company annual financial reports',
    ];

    public const EVENTS = [
        'investment.opportunity.published.v1' => 'investment:read',
        'investment.interest.expressed.v1' => 'investment:read',
        'investment.access.granted.v1' => 'investment:read',
        'companies.financials.submitted.v1' => 'financials:read',
    ];

    public function boot(): void
    {
        config(['api.scopes' => (array) config('api.scopes') + self::SCOPES]);
        config(['api.tier_scopes.1' => array_values(array_unique(array_merge((array) config('api.tier_scopes.1', []), array_keys(self::SCOPES))))]);
        config(['api.webhooks.events' => (array) config('api.webhooks.events') + self::EVENTS]);

        if (config()->has('admin.nav')) {
            config(['admin.nav' => array_merge((array) config('admin.nav'), [
                ['label' => 'Investments', 'route' => 'admin.investments.index'],
                ['label' => 'Financials', 'route' => 'admin.financials.index'],
            ])]);
        }

        // The Payments context owns `finance`; until it is merged any admin is finance staff.
        if (! Gate::has('finance')) {
            Gate::define('finance', fn (User $user): bool => (bool) $user->is_admin
                && (! array_key_exists('is_finance', $user->getAttributes()) || (bool) $user->getAttribute('is_finance')));
        }

        $registry = $this->app->make(Registry::class);
        $registry->schema('InvestmentOpportunity', InvestmentOpenApi::opportunitySchema());
        $registry->schema('FinancialReport', InvestmentOpenApi::reportSchema());
        $registry->add(...InvestmentOpenApi::all());

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/investment.php'));
            Route::prefix('api/v1')->name('api.v1.')->middleware('api')->group(base_path('routes/api_investment.php'));
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SendFinancialReminders::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Fiscal years end 31 Dec; remind companies early in the new year, then again before the deadline.
            $schedule->command('financials:remind')->cron((string) config('investment.reminder_cron', '0 9 15 1,4 *'))->onOneServer()->withoutOverlapping();
        });
    }
}
