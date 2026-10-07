<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Investment\Support\InvestmentAccess;
use Domain\Investment\Events\InvestmentEvent;
use Domain\Investment\ValueObjects\CloseReason;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Companies\Models\Company;
use Shared\Outbox\Outbox;

final class ChangeOpportunityStatusHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ChangeOpportunityStatus $command): void
    {
        $opportunity = $this->access->manage($command->opportunityId, $command->actorId);
        $status = $opportunity->statusEnum();

        if ($command->to === 'published') {
            $status->assertCanPublish();

            $company = Company::query()->find($opportunity->company_id);
            if ($company === null || $company->status !== 'active') {
                throw RuleViolation::conflict('Only an active member company can publish a funding round.', 'status');
            }

            if ($opportunity->deadline !== null && $opportunity->deadline->isPast()) {
                throw RuleViolation::invalid('The deadline has passed; set a new one before publishing.', 'deadline');
            }

            $opportunity->forceFill(['status' => 'published', 'published_at' => now()])->save();

            $this->outbox->record(InvestmentEvent::opportunityPublished(
                $opportunity->id, $opportunity->company_id, $company->ownerId(), (string) $opportunity->instrument,
                $opportunity->amount_sought_minor, $opportunity->currency, $command->actorId,
            ));

            return;
        }

        if ($command->to !== 'closed') {
            throw RuleViolation::invalid('Unknown status.', 'status');
        }

        $reason = CloseReason::tryFrom((string) $command->reason) ?? throw RuleViolation::invalid('Say whether the round was funded or withdrawn.', 'reason');
        $status->assertCanClose($reason);

        $opportunity->forceFill(['status' => 'closed', 'close_reason' => $reason->value, 'closed_at' => now()])->save();
        $this->access->log($opportunity->id, $command->actorId, 'closed', note: $reason->value);
    }
}
