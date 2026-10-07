<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Plans;

use App\Models\MembershipPlan;
use App\Models\PlanChangeRequest as PlanChangeRequestModel;
use Domain\Plans\Plan;
use Domain\Plans\Repositories\PlanRepository;

final class EloquentPlanRepository implements PlanRepository
{
    public function find(int $id): ?Plan
    {
        $model = MembershipPlan::query()->find($id);

        return $model === null ? null : $this->toDomain($model);
    }

    public function forTier(string $tierSlug): ?Plan
    {
        $model = MembershipPlan::query()
            ->where('tier_slug', $tierSlug)
            ->orderByDesc('is_active')
            ->orderBy('position')
            ->first();

        return $model === null ? null : $this->toDomain($model);
    }

    public function hasPendingRequests(int $planId): bool
    {
        return PlanChangeRequestModel::query()->where('to_plan_id', $planId)->where('status', 'pending')->exists();
    }

    public function create(array $attributes): int
    {
        return (int) MembershipPlan::query()->create($attributes)->id;
    }

    public function update(int $id, array $attributes): void
    {
        MembershipPlan::query()->whereKey($id)->firstOrFail()->update($attributes);
    }

    public function delete(int $id): void
    {
        MembershipPlan::query()->whereKey($id)->delete();
    }

    private function toDomain(MembershipPlan $model): Plan
    {
        return new Plan(
            id: (int) $model->id,
            name: (string) $model->name,
            tierSlug: (string) $model->tier_slug,
            rank: $model->rank(),
            isActive: (bool) $model->is_active,
            priceCents: $model->price_cents === null ? null : (int) $model->price_cents,
            priceMaxCents: $model->maxCents(),
            currency: (string) $model->currency,
            billingInterval: (string) $model->billing_interval,
            priceMinor: $model->price_minor === null ? null : (int) $model->price_minor,
        );
    }
}
