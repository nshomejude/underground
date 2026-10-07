<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

use Application\Governance\Proposals\Support\ProposalStore;
use Domain\Governance\Proposals\ProposalRuleViolation;
use Domain\Governance\Proposals\ProposalStatus;
use Illuminate\Support\Facades\DB;

final readonly class WithdrawProposalSupportHandler
{
    public function __construct(private ProposalStore $store) {}

    public function __invoke(WithdrawProposalSupport $command): int
    {
        $actor = $this->store->actor($command->actorId);
        $record = $this->store->visibleForUpdate($command->proposalId, $actor);

        // Once the threshold sent it to review the co-signatures are part of the record.
        if ($record->statusEnum() !== ProposalStatus::Submitted) {
            throw ProposalRuleViolation::conflict('Support can only be withdrawn while the proposal is gathering support.', 'proposal-not-open-for-support');
        }

        $deleted = DB::table('proposal_supports')->where('proposal_id', $record->id)->where('user_id', $actor->id)->delete();

        if ($deleted > 0) {
            $record->forceFill(['supporters_count' => DB::table('proposal_supports')->where('proposal_id', $record->id)->count()])->save();
            $this->store->log((int) $record->id, 'support_withdrawn', (int) $actor->id);
        }

        return (int) $record->supporters_count;
    }
}
