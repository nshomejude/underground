<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

use Application\Network\Opportunities\Support\OpportunityAccess;
use Application\Network\Support\ViewerStatus;
use Domain\Network\Opportunities\Events\OpportunityStatusChanged;
use Domain\Network\Opportunities\OpportunityRules;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;

final class ChangeOpportunityStatusHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly OpportunityAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ChangeOpportunityStatus $command): void
    {
        if (! in_array($command->status, [OpportunityRules::STATUS_CLOSED, OpportunityRules::STATUS_WITHDRAWN], true)) {
            throw RuleViolation::invalid('An opportunity can only be closed or withdrawn.', 'status');
        }

        $this->viewers->requireNetworkAccess($command->actorId);
        $record = $this->access->owned($command->actorId, $command->opportunityId, lock: true);

        if ($record->status !== OpportunityRules::STATUS_OPEN) {
            throw RuleViolation::conflict('This opportunity is already '.$record->status.'.');
        }

        $from = $record->status;
        $record->forceFill(['status' => $command->status, 'closed_at' => now()])->save();

        $this->outbox->record(new OpportunityStatusChanged((int) $record->id, $command->actorId, $from, $command->status));
    }
}
