<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

use Application\Network\Opportunities\Support\DealLedger;
use Application\Network\Opportunities\Support\PairRelations;
use Application\Network\Support\ViewerStatus;
use Domain\Network\Connections\ConnectionTargets;
use Domain\Network\Opportunities\DealStage;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityRecord;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityResponseRecord;

final class CreateDealHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly ConnectionTargets $targets,
        private readonly PairRelations $pairs,
        private readonly DealLedger $deals,
    ) {}

    public function __invoke(CreateDeal $command): int
    {
        $this->viewers->requireNetworkAccess($command->ownerId);
        $counterparty = $this->targets->resolve($command->ownerId, $command->counterpartySlug)->userId;

        if ($counterparty === $command->ownerId || $this->pairs->blocked($command->ownerId, $counterparty)) {
            throw RuleViolation::notFound('Member not found.');
        }

        $stage = DealStage::tryFrom($command->stage) ?? throw RuleViolation::invalid('Unknown stage.', 'stage');
        if ($stage->isClosed()) {
            throw RuleViolation::invalid('A new deal starts at an open stage.', 'stage');
        }
        if ($command->valueMinor !== null && $command->valueMinor < 0) {
            throw RuleViolation::invalid('The value cannot be negative.', 'value_minor');
        }

        $connectionId = $this->pairs->acceptedConnectionId($command->ownerId, $counterparty);

        if ($command->opportunityId !== null && ! $this->linkedThrough($command->opportunityId, $command->ownerId, $counterparty)) {
            throw RuleViolation::invalid('That opportunity does not link you to this member.', 'opportunity_id');
        }
        if ($connectionId === null && $command->opportunityId === null) {
            throw RuleViolation::invalid('You can log a deal with a member you are connected to, or through one of your opportunities.', 'counterparty');
        }

        return (int) $this->deals->open(
            ownerId: $command->ownerId,
            counterpartyId: $counterparty,
            title: $command->title,
            stage: $stage,
            valueMinor: $command->valueMinor,
            currency: $command->currency,
            connectionId: $connectionId,
            opportunityId: $command->opportunityId,
        )->id;
    }

    /** One of the two posted the opportunity and the other responded to it. */
    private function linkedThrough(int $opportunityId, int $a, int $b): bool
    {
        $ownerId = OpportunityRecord::query()->whereKey($opportunityId)->value('member_id');
        if ($ownerId === null || ! in_array((int) $ownerId, [$a, $b], true)) {
            return false;
        }

        return OpportunityResponseRecord::query()
            ->where('opportunity_id', $opportunityId)
            ->where('responder_id', (int) $ownerId === $a ? $b : $a)
            ->exists();
    }
}
