<?php

declare(strict_types=1);

namespace Infrastructure\ApiProduct;

use Domain\ApiProduct\Webhooks\HostResolver;
use Domain\ApiProduct\Webhooks\WebhookUrlGuard;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Infrastructure\ApiProduct\Webhooks\DnsHostResolver;
use Infrastructure\ApiProduct\Webhooks\FanOutWebhooks;
use Interfaces\Http\Middleware\MeterApiUsage;
use Shared\Events\OutboxEventPublished;

/** Wires the API product layer: metering middleware, webhooks fan-out, SSRF guard, member and docs routes. */
final class ApiProductServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(HostResolver::class, DnsHostResolver::class);
        $this->app->bind(WebhookUrlGuard::class, function ($app): WebhookUrlGuard {
            $require = config('api.webhooks.require_https');

            return new WebhookUrlGuard(
                $app->make(HostResolver::class),
                $require === null ? $app->isProduction() : filter_var($require, FILTER_VALIDATE_BOOLEAN),
            );
        });
    }

    public function boot(): void
    {
        $this->app['router']->aliasMiddleware('api.meter', MeterApiUsage::class);

        Event::listen(OutboxEventPublished::class, FanOutWebhooks::class);

        // Member pages (/account/api, /developers) live in their own route file (it applies the web group itself).
        $this->loadRoutesFrom(base_path('routes/api_product.php'));
    }
}
