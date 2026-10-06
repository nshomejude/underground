<?php

declare(strict_types=1);

namespace Domain\Plans\Repositories;

use Domain\Plans\PlanChangeRequest;
use Domain\Shared\Exceptions\RuleViolation;

interface PlanChangeRequestRepository
{
    /** Pass $forUpdate inside a transaction to lock the row until it commits. */
    public function find(int $id, bool $forUpdate = false): ?PlanChangeRequest;

    /** The member's newest request that still awaits review. */
    public function pendingFor(int $userId, bool $forUpdate = false): ?PlanChangeRequest;

    /**
     * Persists the aggregate (assigning its id when new).
     *
     * @throws RuleViolation (409) when the member already has a pending request
     */
    public function save(PlanChangeRequest $request): void;
}
