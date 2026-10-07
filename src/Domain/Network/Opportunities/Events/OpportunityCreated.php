<?php

declare(strict_types=1);

namespace Domain\Network\Opportunities\Events;

/** network.opportunity.created.v1: a member posted a B2B opportunity. */
final class OpportunityCreated extends OpportunityEvent
{
    public function __construct(
        public readonly int $opportunityId,
        public readonly int $memberId,
        public readonly string $kind,
    ) {
        parent::__construct();
    }

    public function type(): string
    {
        return 'network.opportunity.created.v1';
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
            'kind' => $this->kind,
        ];
    }
}
