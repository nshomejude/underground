<?php

declare(strict_types=1);

namespace Application\Companies\Support;

use App\Models\User;
use Domain\Companies\Policies\CompanyAccessPolicy;
use Domain\Companies\ValueObjects\CompanyRole;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Companies\Models\Company;
use Infrastructure\Companies\Models\CompanyMember;

/** Loads a company for an actor and applies CompanyAccessPolicy (404 for outsiders, 403 for staff). */
final class CompanyAccess
{
    public function roleOf(int $companyId, int $userId): ?CompanyRole
    {
        $role = CompanyMember::query()->where('company_id', $companyId)->where('user_id', $userId)->value('role');

        return $role === null ? null : CompanyRole::from((string) $role);
    }

    public function isAdmin(int $userId): bool
    {
        return (bool) User::query()->whereKey($userId)->value('is_admin');
    }

    /** The company the user acts for, or null. */
    public function companyIdFor(int $userId): ?int
    {
        $id = CompanyMember::query()->where('user_id', $userId)->value('company_id');

        return $id === null ? null : (int) $id;
    }

    public function view(int $companyId, int $actorId): Company
    {
        $company = $this->find($companyId);
        CompanyAccessPolicy::assertCanView($this->roleOf($companyId, $actorId), $this->isAdmin($actorId));

        return $company;
    }

    /** Loads and locks the company for a change by its owner/admin or a staff admin. */
    public function manage(int $companyId, int $actorId): Company
    {
        $company = $this->find($companyId, lock: true);
        CompanyAccessPolicy::assertCanManage($this->roleOf($companyId, $actorId), $this->isAdmin($actorId));

        return $company;
    }

    public function manageMembers(int $companyId, int $actorId): Company
    {
        $company = $this->find($companyId, lock: true);
        CompanyAccessPolicy::assertCanManageMembers($this->roleOf($companyId, $actorId), $this->isAdmin($actorId));

        return $company;
    }

    public function adminOnly(int $actorId): void
    {
        if (! $this->isAdmin($actorId)) {
            throw RuleViolation::forbidden('Only staff admins can do this.');
        }
    }

    public function find(int $companyId, bool $lock = false): Company
    {
        $query = Company::query()->whereKey($companyId);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? throw RuleViolation::notFound('Company not found.');
    }
}
