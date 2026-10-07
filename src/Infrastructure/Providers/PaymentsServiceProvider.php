<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use App\Models\User;
use Domain\Payments\ChannelResolver;
use Domain\Payments\GatewaySelector;
use Domain\Payments\PaymentIntentRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Payments\ConfigGatewaySelector;
use Infrastructure\Payments\Console\ExpireStalePaymentsCommand;
use Infrastructure\Payments\Console\ReconcilePaymentsCommand;
use Infrastructure\Payments\DatabasePaymentIntentRepository;
use Infrastructure\Payments\FakeGateway;
use Interfaces\Http\Api\V1\Payments\OpenApiOperations;
use Shared\Api\OpenApi\Registry;

/**
 * Payments core: bindings, the `finance` gate, routes (web, provider webhooks, API v1),
 * API scopes and webhook events, OpenAPI operations, and the expiry/reconcile schedule.
 */
final class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentIntentRepository::class, DatabasePaymentIntentRepository::class);
        $this->app->bind(GatewaySelector::class, ConfigGatewaySelector::class);
        $this->app->bind('payments.gateway.fake', FakeGateway::class);
        $this->app->tag(['payments.gateway.fake'], 'payments.gateways');
        $this->app->bind(ChannelResolver::class, static fn (): ChannelResolver => new ChannelResolver(
            (array) config('payments.msisdn_prefixes', []),
        ));
    }

    public function boot(): void
    {
        // Finance staff: admins flagged is_finance (any admin while the column does not exist yet).
        // A model built without the attribute (e.g. fresh from a factory) is checked against the stored row.
        Gate::define('finance', static function (User $user): bool {
            if (! $user->is_admin) {
                return false;
            }
            if (array_key_exists('is_finance', $user->getAttributes())) {
                return (bool) $user->is_finance;
            }
            if (! Schema::hasColumn('users', 'is_finance')) {
                return true;
            }

            return (bool) User::query()->whereKey($user->getKey())->value('is_finance');
        });

        RateLimiter::for('payments-webhook', static fn (Request $request): Limit => Limit::perMinute(
            max(1, (int) config('payments.webhook_rate_limit', 120)),
        )->by('payments-webhook:'.$request->ip()));

        $this->registerApiProduct();
        $this->registerRoutes();

        if ($this->app->runningInConsole()) {
            $this->commands([ReconcilePaymentsCommand::class, ExpireStalePaymentsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('payments:expire')->everyFiveMinutes()->withoutOverlapping();
        });
    }

    private function registerApiProduct(): void
    {
        config(['api.scopes' => (array) config('api.scopes') + [
            'payments:read' => 'Read your payments',
            'payments:write' => 'Start mobile-money payments',
        ]]);
        config(['api.tier_scopes.1' => array_values(array_unique(array_merge(
            (array) config('api.tier_scopes.1', []), ['payments:read', 'payments:write'],
        )))]);
        config(['api.webhooks.events' => (array) config('api.webhooks.events') + [
            'payments.payment.initiated.v1' => 'payments:read',
            'payments.payment.succeeded.v1' => 'payments:read',
            'payments.payment.failed.v1' => 'payments:read',
            'payments.payment.refunded.v1' => 'payments:read',
        ]]);

        OpenApiOperations::register($this->app->make(Registry::class));
    }

    private function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware('web')->group(base_path('routes/payments.php'));
        Route::middleware('throttle:payments-webhook')->group(base_path('routes/payments_webhooks.php'));
        Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(base_path('routes/api_payments.php'));
    }
}
