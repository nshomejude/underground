<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Investment\Support\InvestmentAccess;
use Domain\Investment\Events\InvestmentEvent;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Investment\Models\InvestmentInterest;
use Shared\Outbox\Outbox;

final class DecideDataRoomAccessHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(DecideDataRoomAccess $command): void
    {
        $interest = InvestmentInterest::query()->find($command->interestId) ?? throw RuleViolation::notFound('Request not found.');
        $opportunity = $this->access->manage($interest->opportunity_id, $command->actorId);
        $interest = InvestmentInterest::query()->whereKey($interest->id)->lockForUpdate()->firstOrFail();

        $to = $command->grant ? 'granted' : 'declined';
        if ($interest->access === $to) {
            return;
        }

        if ($command->grant && $this->access->isBlocked($interest->investor_id, $opportunity->company_id)) {
            throw RuleViolation::conflict('You cannot share the data room with a blocked user.', 'access');
        }

        $interest->forceFill(['access' => $to, 'decided_by' => $command->actorId, 'decided_at' => now()])->save();
        $this->access->log($opportunity->id, $command->actorId, 'access.'.$to, 'interest', $interest->id);

        if ($command->grant) {
            $this->outbox->record(InvestmentEvent::accessGranted($interest->id, $opportunity->id, $opportunity->company_id, $interest->investor_id, $command->actorId));
        }
    }
}
