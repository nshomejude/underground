<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

use Application\Governance\Proposals\Support\ProposalAttributes;
use Application\Governance\Proposals\Support\ProposalStore;
use Application\Governance\Proposals\Support\ProposalSubmitter;

final readonly class UpdateProposalHandler
{
    public function __construct(
        private ProposalStore $store,
        private ProposalSubmitter $submitter,
    ) {}

    public function __invoke(UpdateProposal $command): int
    {
        $actor = $this->store->actor($command->actorId);
        $record = $this->store->visibleForUpdate($command->proposalId, $actor);
        $record->toDomain()->assertCanEdit((int) $actor->id);

        $record->forceFill(ProposalAttributes::from($command->data))->save();
        $this->store->log((int) $record->id, 'updated', (int) $actor->id);

        if ($command->submit) {
            $this->store->assertGoodStanding($actor, 'submit proposals');
            $this->submitter->submit($record, (int) $actor->id);
        }

        return (int) $record->id;
    }
}
