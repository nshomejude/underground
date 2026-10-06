<?php

declare(strict_types=1);

namespace Shared\Api;

use App\Models\User;
use DateTimeInterface;
use Laravel\Sanctum\NewAccessToken;
use Shared\Exceptions\DomainRuleViolation;

/** Issues API keys (Sanctum tokens) whose abilities never exceed what ScopePolicy allows. */
final class ApiKeys
{
    public function __construct(private readonly ScopePolicy $policy) {}

    /**
     * The plain-text key is on the returned token and is shown to the member once.
     *
     * @param  list<string>  $scopes
     */
    public function issue(User $user, string $name, array $scopes, ?DateTimeInterface $expiresAt = null): NewAccessToken
    {
        $granted = $this->policy->grantable($user, $scopes);

        if ($granted === [] || count($granted) !== count(array_unique($scopes))) {
            $denied = array_values(array_diff($scopes, $granted));

            throw new DomainRuleViolation(
                'Your tier or verification state does not permit the requested scopes.',
                'scope-not-permitted', 403, ['denied_scopes' => $denied],
            );
        }

        $expiresAt ??= now()->addDays((int) config('sanctum.default_key_ttl_days', 365));

        return $user->createToken($name, $granted, $expiresAt);
    }
}
