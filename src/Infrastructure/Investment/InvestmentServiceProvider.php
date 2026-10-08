<?php

declare(strict_types=1);

namespace Infrastructure\Investment;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Investment\Console\SendFinancialReminders;
use Infrastructure\Investment\Console\SnapshotGrowth;
use Infrastructure\Investment\Http\Api\InvestmentOpenApi;
use Shared\Api\OpenApi\Registry;

/**
 * Investment context (ERP agent 11): funding rounds and data rooms, verified investors, annual company
 * financials and growth analytics. Registers routes, scopes, webhook events, OpenAPI operations, the
 * yearly reminder schedule.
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

        $registry = $this->app->make(Registry::class);
        $registry->schema('InvestmentOpportunity', InvestmentOpenApi::opportunitySchema());
        $registry->schema('FinancialReport', InvestmentOpenApi::reportSchema());
        $registry->add(...InvestmentOpenApi::all());

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/investment.php'));
            Route::prefix('api/v1')->name('api.v1.')->middleware('api')->group(base_path('routes/api_investment.php'));
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SendFinancialReminders::class, SnapshotGrowth::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Fiscal years end 31 Dec; remind companies early in the new year, then again before the deadline.
            $schedule->command('financials:remind')->cron((string) config('investment.reminder_cron', '0 9 15 1,4 *'))->onOneServer()->withoutOverlapping();
            // Partners read growth aggregates from this snapshot only, never live data (M3).
            $schedule->command('investment:snapshot-growth')->cron((string) config('investment.growth.snapshot_cron', '30 2 * * 1'))->onOneServer()->withoutOverlapping();
        });
    }
}
