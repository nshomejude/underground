<?php

declare(strict_types=1);

namespace Domain\Network\Opportunities\Events;

/** network.opportunity.status_changed.v1: the owner closed or withdrew a posting. */
final class OpportunityStatusChanged extends OpportunityEvent
{
    public function __construct(
        public readonly int $opportunityId,
        public readonly int $memberId,
        public readonly string $from,
        public readonly string $to,
    ) {
        parent::__construct();
    }

    public function type(): string
    {
        return 'network.opportunity.status_changed.v1';
    }

    public function aggregateType(): string
    {
        return 'opportunity';
    }

    public function aggregateId(): string
    {
        return (string) $this->opportunityId;
    }

    public function actorId(): ?string
    {
        return (string) $this->memberId;
    }

    public function payload(): array
    {
        return [
            'opportunity_id' => (string) $this->opportunityId,
            'member_id' => (string) $this->memberId,
            'from' => $this->from,
            'to' => $this->to,
        ];
    }
}
