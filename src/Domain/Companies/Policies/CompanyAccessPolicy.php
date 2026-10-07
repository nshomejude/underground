<?php

declare(strict_types=1);

namespace Domain\Companies\Policies;

use Domain\Companies\ValueObjects\CompanyRole;
use Domain\Shared\Exceptions\RuleViolation;

/**
 * Who may do what to a company. Staff admins may do everything; otherwise the user's role in that
 * company decides. Someone with no role is told the company does not exist (404, not 403).
 */
final class CompanyAccessPolicy
{
    public static function assertCanView(?CompanyRole $role, bool $isAdmin): void
    {
        if (! $isAdmin && $role === null) {
            throw RuleViolation::notFound('Company not found.');
        }
    }

    public static function assertCanManage(?CompanyRole $role, bool $isAdmin): void
    {
        self::assertCanView($role, $isAdmin);

        if (! $isAdmin && $role?->canManageProfile() !== true) {
            throw RuleViolation::forbidden('Only the company owner or an admin can change this.');
        }
    }

    public static function assertCanManageMembers(?CompanyRole $role, bool $isAdmin): void
    {
        self::assertCanView($role, $isAdmin);

        if (! $isAdmin && $role?->canManageMembers() !== true) {
            throw RuleViolation::forbidden('Only the company owner can manage its users.');
        }
    }
}
