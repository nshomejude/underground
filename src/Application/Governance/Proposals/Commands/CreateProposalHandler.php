<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

use Application\Governance\Proposals\Support\ProposalAttributes;
use Application\Governance\Proposals\Support\ProposalStore;
use Application\Governance\Proposals\Support\ProposalSubmitter;
use Domain\Governance\Proposals\ProposalStatus;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;

final readonly class CreateProposalHandler
{
    public function __construct(
        private ProposalStore $store,
        private ProposalSubmitter $submitter,
    ) {}

    public function __invoke(CreateProposal $command): int
    {
        $actor = $this->store->actor($command->actorId);
        $this->store->assertGoodStanding($actor, 'suggest policy changes');

        $record = ProposalRecord::query()->create(ProposalAttributes::from($command->data) + [
            'author_id' => $actor->id,
            'company_id' => $this->store->companyOf($actor),
            'status' => ProposalStatus::Draft->value,
        ]);
        $this->store->log((int) $record->id, 'created', (int) $actor->id);

        if ($command->submit) {
            $this->submitter->submit($record, (int) $actor->id);
        }

        return (int) $record->id;
    }
}
