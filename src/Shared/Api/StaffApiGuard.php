<?php

declare(strict_types=1);

namespace Shared\Api;

use App\Models\User;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\Gate;

/**
 * The one rule for staff powers outside the /admin web area (API keys, handlers reached by
 * the API): a staff member is an admin who has two-factor authentication on (when the app
 * requires it, as /admin does); finance staff additionally pass the `finance` gate.
 *
 * Staff API scopes live in `api.staff_scopes` (never in the member catalogue). Who may hold
 * each one is `api.staff_scope_rules`: scope => list of alternatives, each 'staff', 'finance'
 * or 'gate:<ability>' (for non-admin holders such as benefit partners or the operator).
 */
final class StaffApiGuard
{
    public static function isStaff(?User $user): bool
    {
        return $user !== null
            && (bool) $user->is_admin
            && (! config('auth.require_admin_two_factor') || $user->hasTwoFactorEnabled());
    }

    public static function isFinance(?User $user): bool
    {
        return self::isStaff($user) && Gate::forUser($user)->allows('finance');
    }

    public static function assertStaff(User|int|null $user, bool $finance = false): void
    {
        $user = is_int($user) ? User::query()->find($user) : $user;

        if (! ($finance ? self::isFinance($user) : self::isStaff($user))) {
            throw RuleViolation::forbidden($finance
                ? 'Finance staff with two-factor authentication are required.'
                : 'Staff administrators with two-factor authentication are required.');
        }
    }

    /** @return array<string, string> scope => description */
    public static function scopes(): array
    {
        return (array) config('api.staff_scopes', []);
    }

    public static function isStaffScope(string $scope): bool
    {
        return array_key_exists($scope, self::scopes());
    }

    /** Whether this user may hold (and use) a staff scope right now. */
    public static function mayHold(?User $user, string $scope): bool
    {
        if ($user === null || ! self::isStaffScope($scope)) {
            return false;
        }

        foreach ((array) (config('api.staff_scope_rules.'.str_replace('.', '_', $scope)) ?? ['staff']) as $rule) {
            $ok = match (true) {
                $rule === 'staff' => self::isStaff($user),
                $rule === 'finance' => self::isFinance($user),
                str_starts_with((string) $rule, 'gate:') => Gate::forUser($user)->allows(substr((string) $rule, 5)),
                default => false,
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }

    /**
     * Register staff scopes from a provider's boot().
     *
     * @param  array<string, string>  $scopes  scope => description
     * @param  list<string>  $rules  who may hold them (see class doc); default staff only
     */
    public static function register(array $scopes, array $rules = ['staff']): void
    {
        config(['api.staff_scopes' => self::scopes() + $scopes]);
        foreach (array_keys($scopes) as $scope) {
            config(['api.staff_scope_rules.'.str_replace('.', '_', $scope) => $rules]);
        }
    }
}
