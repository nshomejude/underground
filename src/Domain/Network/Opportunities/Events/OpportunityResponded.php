<?php

declare(strict_types=1);

namespace Domain\Network\Opportunities\Events;

/** network.opportunity.responded.v1: a member expressed interest; member_id is the opportunity owner. */
final class OpportunityResponded extends OpportunityEvent
{
    public function __construct(
        public readonly int $responseId,
        public readonly int $opportunityId,
        public readonly int $ownerId,
        public readonly int $responderId,
    ) {
        parent::__construct();
    }

    public function type(): string
    {
        return 'network.opportunity.responded.v1';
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
        return (string) $this->responderId;
    }

    public function payload(): array
    {
        return [
            'response_id' => (string) $this->responseId,
            'opportunity_id' => (string) $this->opportunityId,
            'member_id' => (string) $this->ownerId,
            'responder_id' => (string) $this->responderId,
        ];
    }
}
