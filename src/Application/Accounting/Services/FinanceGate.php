<?php

declare(strict_types=1);

namespace Application\Accounting\Services;

use App\Models\User;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * The `finance` ability: an admin with users.is_finance = true, or any admin while
 * that column does not exist yet (contract section 1). Defined here only when the
 * Payments context has not defined it already.
 */
final class FinanceGate
{
    private static ?bool $hasColumn = null;

    public static function define(): void
    {
        if (Gate::has('finance')) {
            return;
        }

        Gate::define('finance', static function (User $user): bool {
            if (! $user->is_admin) {
                return false;
            }
            self::$hasColumn ??= Schema::hasColumn('users', 'is_finance');

            return ! self::$hasColumn || (bool) $user->getAttribute('is_finance');
        });
    }

    public static function forgetSchema(): void
    {
        self::$hasColumn = null;
    }

    /** Throws 403 unless the actor may use finance features. */
    public static function authorize(?int $actorId): User
    {
        $user = $actorId === null ? null : User::query()->find($actorId);

        if (! $user instanceof User || ! Gate::forUser($user)->allows('finance')) {
            throw RuleViolation::forbidden('Finance access is required.');
        }

        return $user;
    }
}
