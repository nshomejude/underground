<?php

declare(strict_types=1);

namespace Domain\RevenueSharing\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;
use Shared\Events\DomainEvent;

/**
 * Revenue-sharing outbox events (docs/contracts/erp-contracts.md section 4):
 *  - revenue_share.allocation.recorded.v1: source_event_id, kind (allocation|reversal), intent_id, purpose,
 *    channel, gross_minor, currency, occurred_on, unmapped (bool), shares (list of {beneficiary, amount_minor, percent_bp, rule_id})
 *  - revenue_share.settlement.recorded.v1: settlement_id, beneficiary, amount_minor, currency, settled_on, method, reference
 *  - revenue_share.rule.changed.v1: rule_id, purpose, effective_from, shares ({beneficiary: percent_bp})
 */
final class RevenueShareEvent implements DomainEvent
{
    private readonly string $uuid;

    private readonly DateTimeImmutable $occurredAt;

    /** @param array<string, mixed> $payload */
    private function __construct(
        private readonly string $type,
        private readonly string $aggregateType,
        private readonly string $aggregateId,
        private readonly ?string $actorId,
        private readonly array $payload,
    ) {
        $this->uuid = (string) Str::uuid();
        $this->occurredAt = new DateTimeImmutable;
    }

    /** @param array<string, mixed> $payload */
    public static function allocationRecorded(array $payload): self
    {
        return new self('revenue_share.allocation.recorded.v1', 'revenue_allocation', (string) $payload['intent_id'], null, $payload);
    }

    /** @param array<string, mixed> $payload */
    public static function settlementRecorded(array $payload, ?string $actorId): self
    {
        return new self('revenue_share.settlement.recorded.v1', 'revenue_settlement', (string) $payload['settlement_id'], $actorId, $payload);
    }

    /** @param array<string, mixed> $payload */
    public static function ruleChanged(array $payload, ?string $actorId): self
    {
        return new self('revenue_share.rule.changed.v1', 'revenue_split_rule', (string) $payload['rule_id'], $actorId, $payload);
    }

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function aggregateType(): string
    {
        return $this->aggregateType;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }

    public function actorId(): ?string
    {
        return $this->actorId;
    }

    public function payload(): array
    {
        return $this->payload;
    }
}
