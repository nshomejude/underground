<?php

declare(strict_types=1);

namespace Shared;

use App\Services\MemberAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Shared\Api\Middleware\AuthenticateApiKey;
use Shared\Api\Middleware\ConditionalEtag;
use Shared\Api\Middleware\RequireScope;
use Shared\Api\OpenApi\Registry;
use Shared\Outbox\Outbox;

/**
 * STAND-IN wiring for the shared core (bus, outbox, API middleware aliases, rate limiter).
 * Delete this provider when the core's real service provider is merged.
 */
final class SharedStandInServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Outbox::class);
        $this->app->singleton(Registry::class);
    }

    public function boot(): void
    {
        $router = $this->app['router'];
        $router->aliasMiddleware('api.key', AuthenticateApiKey::class);
        $router->aliasMiddleware('api.scope', RequireScope::class);
        $router->aliasMiddleware('api.etag', ConditionalEtag::class);

        RateLimiter::for('api-tier', function (Request $request) {
            $user = $request->user();
            $tier = $user ? app(MemberAccess::class)->tierSlug($user) : null;

            return Limit::perMinute((int) config('api.rate_per_minute.'.($tier ?? 'corporate-affiliate'), 120))
                ->by((string) ($user?->currentAccessToken()?->id ?? $request->ip()));
        });
    }
}
