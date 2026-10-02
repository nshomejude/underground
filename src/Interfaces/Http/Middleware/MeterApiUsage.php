<?php

declare(strict_types=1);

namespace Interfaces\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Infrastructure\ApiProduct\Metering\UsageMeter;
use Symfony\Component\HttpFoundation\Response;

/**
 * `api.meter`: enforces the member's monthly quota (problem+json 429 with Retry-After) and records one
 * `api_usage` row per request (key, endpoint, status, latency). Place after `api.key`.
 */
final class MeterApiUsage
{
    public function __construct(private readonly UsageMeter $meter) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        $request->attributes->set('api_started_at', hrtime(true));
        $request->attributes->set('api_tier', $this->meter->tier($user));
        $quota = $this->meter->quota($user);
        $used = $this->meter->used($user);

        if ($used >= $quota) {
            $retry = $this->meter->secondsUntilReset();
            $request->attributes->set('api_quota_blocked', true);

            return response()->json([
                'type' => 'about:blank',
                'title' => 'Monthly quota exceeded',
                'status' => 429,
                'detail' => "Your plan includes {$quota} API requests per month and all of them have been used. The quota resets on the first day of next month.",
                'quota' => $quota,
                'used' => $used,
            ], 429, [
                'Content-Type' => 'application/problem+json',
                'Retry-After' => (string) $retry,
                'X-Quota-Limit' => (string) $quota,
                'X-Quota-Remaining' => '0',
            ]);
        }

        $this->meter->increment($user);

        $response = $next($request);
        $response->headers->set('X-Quota-Limit', (string) $quota);
        $response->headers->set('X-Quota-Remaining', (string) max(0, $quota - $used - 1));

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        $user = $request->user();
        if ($user === null || ! $request->attributes->has('api_started_at')) {
            return;
        }

        $latency = (int) round((hrtime(true) - (int) $request->attributes->get('api_started_at')) / 1_000_000);
        $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;

        $this->meter->record(
            is_object($token) && isset($token->id) ? (int) $token->id : null,
            (int) $user->getAuthIdentifier(),
            $request->method(),
            $request->route()?->uri() ?? $request->path(),
            $request->attributes->get('api_quota_blocked') ? 429 : $response->getStatusCode(),
            $latency,
        );
    }
}
