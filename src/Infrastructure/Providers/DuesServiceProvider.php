<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use Domain\Dues\Repositories\DuesInvoiceRepository;
use Domain\Shared\Contracts\CompanyStanding;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Console\Dues\DuesCommands;
use Infrastructure\Listeners\Dues\ApplyPaymentOutcome;
use Infrastructure\Persistence\Eloquent\Dues\DuesAwareCompanyStanding;
use Infrastructure\Persistence\Eloquent\Dues\EloquentDuesInvoiceRepository;
use Interfaces\Http\Api\V1\Dues\DuesOpenApi;
use Shared\Api\OpenApi\Registry;
use Shared\Events\OutboxEventPublished;

/**
 * Dues and subscriptions (ERP agent 4): dues schedules and invoices, plan checkout,
 * the dues-aware CompanyStanding, payment-outcome listener, routes, scopes, OpenAPI
 * and the yearly / daily jobs.
 */
final class DuesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DuesInvoiceRepository::class, EloquentDuesInvoiceRepository::class);
        $this->app->bind(CompanyStanding::class, DuesAwareCompanyStanding::class);
    }

    public function boot(): void
    {
        Event::listen(OutboxEventPublished::class, ApplyPaymentOutcome::class);

        $this->registerApiProduct();
        $this->app->make(Registry::class)->add(...DuesOpenApi::all());

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/dues.php'));
            Route::prefix('api/v1')->name('api.v1.')->middleware('api')->group(base_path('routes/api_dues.php'));
        }

        if ($this->app->runningInConsole()) {
            DuesCommands::register();
        }

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('dues:issue')->yearlyOn(1, 2, '06:00')->withoutOverlapping();
            $schedule->command('dues:remind')->dailyAt('09:00')->withoutOverlapping();
            $schedule->command('plans:expire-subscriptions')->dailyAt('00:40')->withoutOverlapping();
        });
    }

    private function registerApiProduct(): void
    {
        config(['api.scopes' => (array) config('api.scopes') + [
            'dues:read' => 'Read your dues invoices',
            'dues:write' => 'Pay your dues invoices',
            'subscriptions:read' => 'Read your plan subscriptions',
        ]]);
        config(['api.tier_scopes.1' => array_values(array_unique(array_merge(
            (array) config('api.tier_scopes.1', []),
            ['dues:read', 'dues:write', 'subscriptions:read'],
        )))]);
        config(['api.webhooks.events' => (array) config('api.webhooks.events') + [
            'dues.invoice.issued.v1' => 'dues:read',
            'dues.invoice.paid.v1' => 'dues:read',
            'plans.subscription.activated.v1' => 'subscriptions:read',
        ]]);
    }
}
