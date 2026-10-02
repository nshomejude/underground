<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Plans;

use App\Models\PlanChangeRequest as Record;
use DateTimeImmutable;
use Domain\Plans\PlanChangeRequest;
use Domain\Plans\Repositories\PlanChangeRequestRepository;

final class EloquentPlanChangeRequestRepository implements PlanChangeRequestRepository
{
    public function find(int $id): ?PlanChangeRequest
    {
        $record = Record::query()->find($id);

        return $record === null ? null : $this->toDomain($record);
    }

    public function pendingFor(int $userId): ?PlanChangeRequest
    {
        $record = Record::query()->where('user_id', $userId)->where('status', 'pending')->latest('id')->first();

        return $record === null ? null : $this->toDomain($record);
    }

    public function save(PlanChangeRequest $request): void
    {
        $attributes = [
            'user_id' => $request->userId,
            'from_plan_id' => $request->fromPlanId,
            'to_plan_id' => $request->toPlanId,
            'status' => $request->status(),
            'amount_cents' => $request->amountCents,
            'note' => $request->note,
            'reviewed_by' => $request->reviewedBy(),
            'reviewed_at' => $request->reviewedAt(),
            'response_note' => $request->responseNote(),
            'applied_at' => $request->appliedAt(),
        ];

        if ($request->id() === null) {
            $request->assignId((int) Record::query()->create($attributes)->id);

            return;
        }

        Record::query()->whereKey($request->id())->update($attributes);
    }

    private function toDomain(Record $record): PlanChangeRequest
    {
        return new PlanChangeRequest(
            id: (int) $record->id,
            userId: (int) $record->user_id,
            fromPlanId: $record->from_plan_id === null ? null : (int) $record->from_plan_id,
            toPlanId: (int) $record->to_plan_id,
            status: (string) $record->status,
            amountCents: $record->amount_cents === null ? null : (int) $record->amount_cents,
            note: $record->note,
            reviewedBy: $record->reviewed_by === null ? null : (int) $record->reviewed_by,
            reviewedAt: $record->reviewed_at === null ? null : DateTimeImmutable::createFromInterface($record->reviewed_at),
            responseNote: $record->response_note,
            appliedAt: $record->applied_at === null ? null : new DateTimeImmutable((string) $record->applied_at),
        );
    }
}
