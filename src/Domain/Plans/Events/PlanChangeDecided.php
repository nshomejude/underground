<?php

declare(strict_types=1);

namespace Domain\Plans\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;
use Shared\Events\DomainEvent;

/** plans.plan_change.decided.v1: staff approved or declined a plan change request. */
final class PlanChangeDecided implements DomainEvent
{
    private readonly string $uuid;

    private readonly DateTimeImmutable $occurredAt;

    public function __construct(
        public readonly int $requestId,
        public readonly int $userId,
        public readonly int $reviewerId,
        /** 'approved' or 'declined'. */
        public readonly string $decision,
        /** True when an approval moved the member's membership to the new tier. */
        public readonly bool $applied,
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
        return 'plans.plan_change.decided.v1';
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
        return (string) $this->reviewerId;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'request_id' => $this->requestId,
            'user_id' => $this->userId,
            'reviewer_id' => $this->reviewerId,
            'decision' => $this->decision,
            'applied' => $this->applied,
        ];
    }
}
