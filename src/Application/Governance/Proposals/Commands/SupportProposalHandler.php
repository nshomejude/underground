<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

use Application\Governance\Proposals\Support\ProposalStore;
use Application\Governance\Proposals\Support\ProposalSubmitter;
use Domain\Governance\Proposals\Events\ProposalEvent;
use Illuminate\Support\Facades\DB;
use Shared\Outbox\Outbox;

final readonly class SupportProposalHandler
{
    public function __construct(
        private ProposalStore $store,
        private ProposalSubmitter $submitter,
        private Outbox $outbox,
    ) {}

    public function __invoke(SupportProposal $command): int
    {
        $actor = $this->store->actor($command->actorId);
        $record = $this->store->visibleForUpdate($command->proposalId, $actor);
        $record->toDomain()->assertCanSupport((int) $actor->id);
        $this->store->assertGoodStanding($actor, 'co-sign proposals');

        // The proposal row is locked, so co-signs are serialised; the unique index is the backstop.
        $inserted = DB::table('proposal_supports')->insertOrIgnore([
            'proposal_id' => $record->id, 'user_id' => $actor->id,
            'company_id' => $this->store->companyOf($actor), 'created_at' => now(),
        ]);

        if ($inserted === 0) {
            return (int) $record->supporters_count;
        }

        $count = DB::table('proposal_supports')->where('proposal_id', $record->id)->count();
        $record->forceFill(['supporters_count' => $count])->save();
        $this->store->log((int) $record->id, 'supported', (int) $actor->id);
        $this->outbox->record(ProposalEvent::supported((int) $record->id, (int) $record->author_id, (int) $actor->id, $count));

        $this->submitter->moveToReviewIfDue($record);

        return $count;
    }
}
