<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\RevenueSharing;

use App\Models\User;
use Application\RevenueSharing\Services\RevenueShareAccess;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\PersonalAccessToken;
use Shared\Exceptions\DomainRuleViolation;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware alias 'revenue_share.key:<scope>': staff keys (Sanctum, Bearer). The
 * key must carry the scope and its owner must, at request time, pass the
 * `finance` gate or be an operator user. Handlers narrow what an operator sees.
 */
final class RequireRevenueShareScope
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
        if (! Gate::forUser($user)->allows('finance') && RevenueShareAccess::operatorBeneficiary($user->id) === null) {
            throw new DomainRuleViolation('Finance or operator access is required.', 'forbidden', 403);
        }

        $token->forceFill(['last_used_at' => now()])->save();
        $request->setUserResolver(static fn (): User => $user->withAccessToken($token));

        return $next($request);
    }
}
