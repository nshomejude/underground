<?php

declare(strict_types=1);

namespace Shared\Api\Http;

use App\Models\User;
use App\Services\MemberAccess;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Shared\Exceptions\DomainRuleViolation;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware alias 'api.key': authenticates a request by `Authorization: Bearer <key>`.
 * Keys are Sanctum personal access tokens (only the SHA-256 hash is stored).
 * The owner must still be a verified, approved member at request time.
 */
final class AuthenticateApiKey
{
    public function __construct(private readonly MemberAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();

        if ($plain === null || $plain === '') {
            throw new AuthenticationException('An API key is required (Authorization: Bearer <key>).');
        }

        $token = PersonalAccessToken::findToken($plain);
        $user = $token?->tokenable;

        if ($token === null || ! $user instanceof User || ($token->expires_at !== null && $token->expires_at->isPast())) {
            throw new AuthenticationException('The API key is invalid or has expired.');
        }

        if (! $this->access->canUseNetwork($user)) {
            throw new DomainRuleViolation('API access requires an approved membership and a verified email.', 'membership-required', 403);
        }

        $token->forceFill(['last_used_at' => now()])->save();

        $request->setUserResolver(static fn (): User => $user->withAccessToken($token));

        return $next($request);
    }
}
