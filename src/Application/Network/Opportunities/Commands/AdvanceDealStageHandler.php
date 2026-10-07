<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

use Application\Network\Opportunities\Support\DealLedger;
use Application\Network\Support\ViewerStatus;
use Domain\Network\Opportunities\DealStage;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\DealRecord;

final class AdvanceDealStageHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly DealLedger $deals,
    ) {}

    public function __invoke(AdvanceDealStage $command): void
    {
        $this->viewers->requireNetworkAccess($command->actorId);
        $to = DealStage::tryFrom($command->stage) ?? throw RuleViolation::invalid('Unknown stage.', 'stage');

        if ($command->valueMinor !== null && $command->valueMinor < 0) {
            throw RuleViolation::invalid('The value cannot be negative.', 'value_minor');
        }

        $deal = DealRecord::query()->whereKey($command->dealId)->involving($command->actorId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('Deal not found.');

        $this->deals->move($deal, $command->actorId, $to, $command->valueMinor, $command->lostReason);
    }
}
