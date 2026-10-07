<?php

declare(strict_types=1);

namespace Infrastructure\Projects;

use App\Models\User;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\Schema;
use Infrastructure\Projects\Models\FundedProject;

/** Authorization for the Projects context (the policy every command and query goes through). */
final class ProjectsAccess
{
    public function isAdmin(?int $userId): bool
    {
        return $userId !== null && (bool) User::query()->whereKey($userId)->value('is_admin');
    }

    /** Finance gate (contracts §1): an admin with users.is_finance, or any admin while that column does not exist. */
    public function isFinance(?int $userId): bool
    {
        if (! $this->isAdmin($userId)) {
            return false;
        }

        return ! Schema::hasColumn('users', 'is_finance')
            || (bool) User::query()->whereKey($userId)->value('is_finance');
    }

    public function assertAdmin(?int $userId): void
    {
        if (! $this->isAdmin($userId)) {
            throw RuleViolation::forbidden('Only administrators can manage projects.');
        }
    }

    public function assertFinance(?int $userId): void
    {
        if (! $this->isFinance($userId)) {
            throw RuleViolation::forbidden('Only finance administrators can record project expenses.');
        }
    }

    /** A project the caller may manage, locked for update when asked. */
    public function managed(int $projectId, bool $lock = false): FundedProject
    {
        $query = FundedProject::query()->whereKey($projectId);
        $project = $lock ? $query->lockForUpdate()->first() : $query->first();

        if ($project === null) {
            throw RuleViolation::notFound('Project not found.');
        }

        return $project;
    }

    /** A project the public may see (404 for drafts, private projects or unknown keys). */
    public function visible(string $idOrSlug): FundedProject
    {
        $project = FundedProject::query()->visible()
            ->where(fn ($q) => ctype_digit($idOrSlug) ? $q->whereKey((int) $idOrSlug)->orWhere('slug', $idOrSlug) : $q->where('slug', $idOrSlug))
            ->first();

        if ($project === null) {
            throw RuleViolation::notFound('Project not found.');
        }

        return $project;
    }
}
