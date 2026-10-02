<?php

declare(strict_types=1);

namespace Domain\Plans\Repositories;

use Domain\Plans\PlanChangeRequest;

interface PlanChangeRequestRepository
{
    public function find(int $id): ?PlanChangeRequest;

    /** The member's newest request that still awaits review. */
    public function pendingFor(int $userId): ?PlanChangeRequest;

    /** Persists the aggregate (assigning its id when new). */
    public function save(PlanChangeRequest $request): void;
}
