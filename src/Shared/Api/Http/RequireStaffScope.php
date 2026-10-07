<?php

declare(strict_types=1);

namespace Shared\Api\Http;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Shared\Api\StaffApiGuard;
use Shared\Exceptions\DomainRuleViolation;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware alias 'api.staff:<scope>': the staff counterpart of 'api.key' + 'api.scope'.
 * The key must carry exactly this staff scope (Sanctum's '*' is refused) and its owner must
 * still be allowed to hold it at request time (StaffApiGuard: admin + 2FA, finance, or the
 * scope's gate), so losing the role or disabling 2FA revokes the key's power immediately.
 */
final class RequireStaffScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $plain = $request->bearerToken();
        $token = $plain === null || $plain === '' ? null : PersonalAccessToken::findToken($plain);
        $user = $token?->tokenable;

        if ($token === null || ! $user instanceof User || ($token->expires_at !== null && $token->expires_at->isPast())) {
            throw new AuthenticationException('A valid API key is required (Authorization: Bearer <key>).');
        }
        if (! in_array($scope, (array) $token->abilities, true)) {
            throw new DomainRuleViolation("This API key lacks the '{$scope}' scope.", 'insufficient-scope', 403, ['required_scope' => $scope]);
        }
        if (! StaffApiGuard::mayHold($user, $scope)) {
            throw new DomainRuleViolation('Staff access with two-factor authentication is required for this key.', 'forbidden', 403);
        }

        $token->forceFill(['last_used_at' => now()])->save();
        $request->setUserResolver(static fn (): User => $user->withAccessToken($token));

        return $next($request);
    }
}
