<?php

declare(strict_types=1);

namespace Shared\StandIn;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Shared\Exceptions\DomainRuleViolation;

/**
 * STAND-IN for the core's API plumbing so Governance/Messaging can be run and tested before the core
 * merges. Delete this folder and its registration in GovernanceMessagingServiceProvider at merge.
 *
 * Test credential: `Authorization: Bearer standin.<userId>.<scope,scope>`.
 */
final class StandInServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (['api.key' => ApiKey::class, 'api.scope' => ApiScope::class, 'api.etag' => ApiEtag::class] as $alias => $class) {
            Route::aliasMiddleware($alias, $class);
        }

        RateLimiter::for('api-tier', fn (Request $request) => Limit::perMinute(600)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        $this->app->make(ExceptionHandler::class)->renderable(function (DomainRuleViolation $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'type' => 'about:blank#'.$e->problem(),
                'title' => $e->getMessage(),
                'status' => $e->status(),
                'detail' => $e->getMessage(),
            ] + $e->extensions(), $e->status(), ['Content-Type' => 'application/problem+json']);
        });
    }
}
