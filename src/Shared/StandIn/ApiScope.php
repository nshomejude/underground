<?php

declare(strict_types=1);

namespace Shared\StandIn;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** STAND-IN for the core's `api.scope:<scope>` middleware (see StandInServiceProvider). */
final class ApiScope
{
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $granted = (array) $request->attributes->get('api_scopes', []);

        foreach ($scopes as $scope) {
            if (! in_array($scope, $granted, true)) {
                return response()->json(['title' => 'Forbidden', 'status' => 403, 'detail' => "Missing scope {$scope}."], 403, ['Content-Type' => 'application/problem+json']);
            }
        }

        return $next($request);
    }
}
