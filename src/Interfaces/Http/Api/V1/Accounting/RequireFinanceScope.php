<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Accounting;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\PersonalAccessToken;
use Shared\Exceptions\DomainRuleViolation;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware alias 'accounting.key:<scope>': the staff counterpart of
 * 'api.key' + 'api.scope'. Same Sanctum keys (Bearer, hashed), but accounting
 * keys belong to finance staff rather than members, so instead of the member
 * standing / tier policy the owner must pass the `finance` gate at request
 * time (revocation is immediate) and the key must carry the scope.
 */
final class RequireFinanceScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $plain = $request->bearerToken();
        $token = $plain === null || $plain === '' ? null : PersonalAccessToken::findToken($plain);
        $user = $token?->tokenable;

        if ($token === null || ! $user instanceof User || ($token->expires_at !== null && $token->expires_at->isPast())) {
            throw new AuthenticationException('A valid API key is required (Authorization: Bearer <key>).');
        }
        if (! $token->can($scope)) {
            throw new DomainRuleViolation("This API key lacks the '{$scope}' scope.", 'insufficient-scope', 403, ['required_scope' => $scope]);
        }
        if (! Gate::forUser($user)->allows('finance')) {
            throw new DomainRuleViolation('Finance access is required.', 'forbidden', 403);
        }

        $token->forceFill(['last_used_at' => now()])->save();
        $request->setUserResolver(static fn (): User => $user->withAccessToken($token));

        return $next($request);
    }
}
