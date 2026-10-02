<?php

declare(strict_types=1);

namespace Shared\Api\Http;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Shared\Api\ScopePolicy;
use Shared\Exceptions\DomainRuleViolation;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware alias 'api.scope:<scope>[,<scope>...]' (must run after 'api.key').
 * Allowed only when the key carries the scope AND the owner's current tier and
 * verification state still permit it (so a downgrade takes effect immediately).
 */
final class RequireScope
{
    public function __construct(private readonly ScopePolicy $policy) {}

    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->currentAccessToken() === null) {
            throw new AuthenticationException('An API key is required.');
        }

        foreach ($scopes as $scope) {
            if (! $user->tokenCan($scope) || ! $this->policy->permits($user, $scope)) {
                throw new DomainRuleViolation(
                    "This API key lacks the '{$scope}' scope.", 'insufficient-scope', 403, ['required_scope' => $scope],
                );
            }
        }

        return $next($request);
    }
}
