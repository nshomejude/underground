<?php

declare(strict_types=1);

namespace Tests\Feature\ApiProduct;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Every API route behind an API key must be metered, or its calls escape usage records and quotas. */
final class EveryKeyedRouteIsMeteredTest extends TestCase
{
    public function test_every_api_key_route_carries_the_meter_middleware(): void
    {
        $unmetered = [];

        foreach (Route::getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();

            if (! str_starts_with($route->uri(), 'api/v1/') || ! in_array('api.key', $middleware, true)) {
                continue;
            }

            if (! in_array('api.meter', $middleware, true)) {
                $unmetered[] = implode('|', $route->methods()).' '.$route->uri();
            }
        }

        $this->assertSame([], $unmetered, 'Routes behind api.key without api.meter');
    }
}
