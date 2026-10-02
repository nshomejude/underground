<?php

declare(strict_types=1);

namespace Shared\Api\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** STAND-IN for the core's `api.scope:<scope>` middleware. */
final class RequireScope
{
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $user = $request->user();
        foreach ($scopes as $scope) {
            if ($user === null || ! $user->tokenCan($scope)) {
                return response()->json(
                    ['type' => 'about:blank', 'title' => 'Forbidden', 'status' => 403, 'detail' => "This API key lacks the [{$scope}] scope."],
                    403,
                    ['Content-Type' => 'application/problem+json'],
                );
            }
        }

        return $next($request);
    }
}
