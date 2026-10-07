<?php

declare(strict_types=1);

namespace Application\Accounting\Services;

use App\Models\User;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\Gate;

/** Accounting's authorisation helper over the single `finance` gate (Payments context). */
final class FinanceGate
{
    /** Throws 403 unless the actor passes the `finance` gate (defined once, by the Payments context). */
    public static function authorize(?int $actorId): User
    {
        $user = $actorId === null ? null : User::query()->find($actorId);

        if (! $user instanceof User || ! Gate::forUser($user)->allows('finance')) {
            throw RuleViolation::forbidden('Finance access is required.');
        }

        return $user;
    }
}
