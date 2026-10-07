<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Investment\Support\InvestmentAccess;
use Domain\Investment\Events\InvestmentEvent;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Investment\Models\InvestmentOpportunity;
use Shared\Outbox\Outbox;

final class ModerateOpportunityHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ModerateOpportunity $command): void
    {
        $this->access->adminOnly($command->actorId);

        $opportunity = InvestmentOpportunity::query()->whereKey($command->opportunityId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('Opportunity not found.');

        $opportunity->forceFill(['is_hidden' => $command->hidden, 'moderation_note' => $command->note])->save();

        $this->access->log($opportunity->id, $command->actorId, $command->hidden ? 'moderation.hidden' : 'moderation.restored', note: $command->note);
        $this->outbox->record(InvestmentEvent::opportunityModerated($opportunity->id, $opportunity->company_id, $command->hidden, $command->actorId));
    }
}
