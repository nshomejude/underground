<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Investment\Support\InvestmentAccess;
use Domain\Investment\Events\InvestmentEvent;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Investment\Models\InvestmentInterest;
use Shared\Outbox\Outbox;

final class ExpressInterestHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ExpressInterest $command): int
    {
        $opportunity = $this->access->view($command->opportunityId, $command->investorId);
        $this->access->assertInvestor($command->investorId);

        if ($opportunity->status !== 'published' || $this->access->companyIdFor($command->investorId) === $opportunity->company_id) {
            throw RuleViolation::conflict('This round is not open for interest.', 'status');
        }

        $interest = InvestmentInterest::query()->where('opportunity_id', $opportunity->id)->where('investor_id', $command->investorId)->lockForUpdate()->first();
        $isNew = $interest === null;
        $interest ??= new InvestmentInterest(['opportunity_id' => $opportunity->id, 'investor_id' => $command->investorId, 'access' => 'none']);

        $interest->fill(['ticket_minor' => $command->ticketMinor, 'message' => $command->message]);

        if ($command->wantsDocuments && in_array($interest->access, ['none', 'declined'], true)) {
            $interest->fill(['wants_documents' => true, 'access' => 'requested', 'decided_by' => null, 'decided_at' => null]);
        }

        $interest->save();

        if ($isNew || $interest->wasChanged('access')) {
            $this->outbox->record(InvestmentEvent::interestExpressed($interest->id, $opportunity->id, $opportunity->company_id, $command->investorId, $interest->wants_documents));
        }

        return $interest->id;
    }
}
