<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

use Application\Governance\Proposals\Support\ProposalStore;
use Application\Governance\Proposals\Support\ProposalSubmitter;

final readonly class SubmitProposalHandler
{
    public function __construct(
        private ProposalStore $store,
        private ProposalSubmitter $submitter,
    ) {}

    public function __invoke(SubmitProposal $command): void
    {
        $actor = $this->store->actor($command->actorId);
        $record = $this->store->visibleForUpdate($command->proposalId, $actor);
        $this->store->assertGoodStanding($actor, 'submit proposals');

        $this->submitter->submit($record, (int) $actor->id);
    }
}
