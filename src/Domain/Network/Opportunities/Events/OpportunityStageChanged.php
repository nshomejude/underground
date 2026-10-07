<?php

declare(strict_types=1);

namespace Domain\Network\Opportunities\Events;

/**
 * network.opportunity.stage_changed.v1: a deal moved along the pipeline
 * (including its creation, from = null). The aggregate is the deal;
 * `opportunity_id` is the posting the deal came from, or null.
 */
final class OpportunityStageChanged extends OpportunityEvent
{
    public function __construct(
        public readonly int $dealId,
        public readonly ?int $opportunityId,
        public readonly int $memberId,
        public readonly int $counterpartyId,
        public readonly ?string $from,
        public readonly string $to,
        public readonly ?int $valueMinor,
        public readonly ?string $currency,
    ) {
        parent::__construct();
    }

    public function type(): string
    {
        return 'network.opportunity.stage_changed.v1';
    }

    public function aggregateType(): string
    {
        return 'deal';
    }

    public function aggregateId(): string
    {
        return (string) $this->dealId;
    }

    public function actorId(): ?string
    {
        return (string) $this->memberId;
    }

    public function payload(): array
    {
        return [
            'opportunity_id' => $this->opportunityId === null ? null : (string) $this->opportunityId,
            'deal_id' => (string) $this->dealId,
            'member_id' => (string) $this->memberId,
            'counterparty_id' => (string) $this->counterpartyId,
            'from' => $this->from,
            'to' => $this->to,
            'value_minor' => $this->valueMinor,
            'currency' => $this->currency,
        ];
    }
}
