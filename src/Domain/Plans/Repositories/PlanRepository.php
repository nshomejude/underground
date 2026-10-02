<?php

declare(strict_types=1);

namespace Domain\Plans\Repositories;

use Domain\Plans\Plan;

interface PlanRepository
{
    public function find(int $id): ?Plan;

    /** The plan for a tier slug (active ones first), or null. */
    public function forTier(string $tierSlug): ?Plan;

    /** True when a pending change request targets this plan. */
    public function hasPendingRequests(int $planId): bool;

    /**
     * Catalogue maintenance (staff). Attributes are the membership_plans columns.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): int;

    /** @param  array<string, mixed>  $attributes */
    public function update(int $id, array $attributes): void;

    public function delete(int $id): void;
}
