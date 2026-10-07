<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

use Application\Network\Opportunities\Support\DealLedger;
use Application\Network\Opportunities\Support\OpportunityAccess;
use Application\Network\Opportunities\Support\PairRelations;
use Application\Network\Support\ViewerStatus;
use Domain\Network\Opportunities\DealStage;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityResponseRecord;

final class DecideOpportunityResponseHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly OpportunityAccess $access,
        private readonly PairRelations $pairs,
        private readonly DealLedger $deals,
    ) {}

    public function __invoke(DecideOpportunityResponse $command): ?int
    {
        $this->viewers->requireNetworkAccess($command->actorId);
        $opportunity = $this->access->owned($command->actorId, $command->opportunityId);

        $response = OpportunityResponseRecord::query()
            ->whereKey($command->responseId)->where('opportunity_id', $opportunity->id)
            ->lockForUpdate()->first();

        if ($response === null || $this->pairs->blocked($command->actorId, (int) $response->responder_id)) {
            throw RuleViolation::notFound('Response not found.');
        }
        if ($response->status !== 'pending') {
            throw RuleViolation::conflict('This response was already '.$response->status.'.');
        }

        $response->forceFill(['status' => $command->accept ? 'accepted' : 'declined', 'decided_at' => now()])->save();

        if (! $command->accept) {
            return null;
        }

        $deal = $this->deals->open(
            ownerId: $command->actorId,
            counterpartyId: (int) $response->responder_id,
            title: $opportunity->title,
            stage: DealStage::Contacted,
            valueMinor: $opportunity->value_max_minor ?? $opportunity->value_min_minor,
            currency: $opportunity->currency,
            connectionId: $this->pairs->acceptedConnectionId($command->actorId, (int) $response->responder_id),
            opportunityId: (int) $opportunity->id,
        );

        return (int) $deal->id;
    }
}
