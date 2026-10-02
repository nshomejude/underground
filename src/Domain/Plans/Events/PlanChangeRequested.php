<?php

declare(strict_types=1);

namespace Domain\Plans\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;
use Shared\Events\DomainEvent;

/** plans.plan_change.requested.v1: a member asked to move to another plan. */
final class PlanChangeRequested implements DomainEvent
{
    private readonly string $uuid;

    private readonly DateTimeImmutable $occurredAt;

    public function __construct(
        public readonly int $requestId,
        public readonly int $userId,
        public readonly ?int $fromPlanId,
        public readonly int $toPlanId,
        public readonly ?int $amountCents,
    ) {
        $this->uuid = (string) Str::uuid();
        $this->occurredAt = new DateTimeImmutable;
    }

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function type(): string
    {
        return 'plans.plan_change.requested.v1';
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function aggregateType(): string
    {
        return 'plan_change_request';
    }

    public function aggregateId(): string
    {
        return (string) $this->requestId;
    }

    public function actorId(): ?string
    {
        return (string) $this->userId;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'request_id' => $this->requestId,
            'user_id' => $this->userId,
            'from_plan_id' => $this->fromPlanId,
            'to_plan_id' => $this->toPlanId,
            'amount_cents' => $this->amountCents,
        ];
    }
}
