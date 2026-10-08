<?php

declare(strict_types=1);

namespace Shared;

use App\Models\User;
use App\Services\MemberAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Shared\Api\OpenApi\OpenApiController;
use Shared\Api\OpenApi\PublicEndpoints;
use Shared\Api\OpenApi\Registry;
use Shared\Bus\CommandBus;
use Shared\Bus\HandlerResolver;
use Shared\Bus\LaravelCommandBus;
use Shared\Bus\LaravelQueryBus;
use Shared\Bus\Middleware\AuditLogMiddleware;
use Shared\Bus\Middleware\IdempotencyMiddleware;
use Shared\Bus\Middleware\TransactionMiddleware;
use Shared\Bus\QueryBus;
use Shared\Console\ListFailedOutboxEvents;
use Shared\Console\PruneAuditLogs;
use Shared\Console\PruneIdempotencyKeys;
use Shared\Console\RelayOutbox;
use Shared\Console\RetryOutboxEvent;

final class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(HandlerResolver::class);

        // Order matters: audit (outermost), idempotency, DB transaction (innermost).
        $this->app->singleton(CommandBus::class, fn ($app): CommandBus => new LaravelCommandBus(
            $app->make(HandlerResolver::class),
            [
                $app->make(AuditLogMiddleware::class),
                $app->make(IdempotencyMiddleware::class),
                $app->make(TransactionMiddleware::class),
            ],
        ));
        $this->app->singleton(IdempotencyMiddleware::class);
        $this->app->singleton(QueryBus::class, fn ($app): QueryBus => new LaravelQueryBus($app->make(HandlerResolver::class)));

        $this->app->singleton(Registry::class);
    }

    public function boot(): void
    {
        PublicEndpoints::register($this->app->make(Registry::class));

        RateLimiter::for('api-tier', function (Request $request): Limit {
            // 'throttle' sorts ahead of 'api.key' in Laravel's middleware priority, so the
            // user may not be resolved yet: look the key up directly (same hashed lookup).
            $token = $request->bearerToken() ? PersonalAccessToken::findToken($request->bearerToken()) : null;
            $user = $token?->tokenable;

            if (! $user instanceof User) {
                return Limit::perMinute((int) config('api.rate_limits.guest', 30))->by('ip:'.$request->ip());
            }

            $rank = $this->app->make(MemberAccess::class)->tierRank($user);
            $limit = (int) config('api.rate_limits.'.$rank, config('api.rate_limits.1', 60));

            return Limit::perMinute($limit)->by('key:'.$token->getKey());
        });

        if (! $this->app->routesAreCached()) {
            Route::middleware(['api', 'api.etag'])->prefix('api/v1')
                ->get('/openapi.json', OpenApiController::class)->name('api.v1.openapi');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([RelayOutbox::class, ListFailedOutboxEvents::class, RetryOutboxEvent::class, PruneIdempotencyKeys::class, PruneAuditLogs::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Off when a dedicated `outbox:relay --loop` worker runs (Docker `outbox` service).
            if (config('outbox.schedule', true)) {
                $schedule->command('outbox:relay')->everyMinute()->withoutOverlapping();
            }
            $schedule->command('idempotency:prune')->hourly()->withoutOverlapping();
        });
    }
}
