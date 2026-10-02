<?php

declare(strict_types=1);

namespace Shared\Api\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** STAND-IN for the core's `api.key` middleware: authenticate a Sanctum personal access token. */
final class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->bearerToken() !== null ? Auth::guard('sanctum')->user() : null;
        if ($user === null) {
            return response()->json(
                ['type' => 'about:blank', 'title' => 'Unauthorized', 'status' => 401, 'detail' => 'A valid API key is required.'],
                401,
                ['Content-Type' => 'application/problem+json', 'WWW-Authenticate' => 'Bearer'],
            );
        }
        Auth::shouldUse('sanctum');
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
