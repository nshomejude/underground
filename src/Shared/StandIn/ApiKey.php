<?php

declare(strict_types=1);

namespace Shared\StandIn;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** STAND-IN for the core's `api.key` middleware (see StandInServiceProvider). */
final class ApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $parts = explode('.', (string) $request->bearerToken(), 3);
        $user = count($parts) === 3 && $parts[0] === 'standin' ? User::query()->find((int) $parts[1]) : null;

        if ($user === null) {
            return response()->json(['title' => 'Unauthenticated', 'status' => 401], 401, ['Content-Type' => 'application/problem+json']);
        }

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('api_scopes', array_filter(explode(',', $parts[2])));

        return $next($request);
    }
}
