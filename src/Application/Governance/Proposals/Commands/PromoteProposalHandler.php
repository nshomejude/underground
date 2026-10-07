<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

use Application\Governance\Commands\CreateMotion;
use Application\Governance\Proposals\Support\ProposalStore;
use Domain\Governance\Proposals\Events\ProposalEvent;
use Domain\Governance\Proposals\ProposalStatus;
use Illuminate\Support\Str;
use Shared\Bus\CommandBus;
use Shared\Outbox\Outbox;

final readonly class PromoteProposalHandler
{
    public function __construct(
        private ProposalStore $store,
        private CommandBus $commands,
        private Outbox $outbox,
    ) {}

    public function __invoke(PromoteProposal $command): int
    {
        $admin = $this->store->admin($command->actorId);
        $record = $this->store->visibleForUpdate($command->proposalId, $admin);
        $record->toDomain()->assertCanPromote();

        // The existing motion creation path owns every voting rule (eligibility, window, publishing).
        $motionId = (int) $this->commands->dispatch(new CreateMotion((int) $admin->id, $this->motionData($record->toArray(), $command->motion), $command->publish));

        $record->forceFill(['status' => ProposalStatus::Promoted->value, 'motion_id' => $motionId, 'promoted_at' => now()])->save();
        $this->store->log((int) $record->id, 'promoted', (int) $admin->id, "Motion #{$motionId}");
        $this->outbox->record(ProposalEvent::promoted((int) $record->id, $motionId, (int) $record->author_id, (int) $admin->id));

        return $motionId;
    }

    /**
     * @param  array<string, mixed>  $proposal
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function motionData(array $proposal, array $overrides): array
    {
        $defaults = (array) config('proposals.motion_defaults', []);

        $body = "Problem\n\n{$proposal['problem']}\n\nProposed change\n\n{$proposal['proposed_change']}";
        if (! empty($proposal['rationale'])) {
            $body .= "\n\nRationale\n\n{$proposal['rationale']}";
        }
        $body .= "\n\n(From member proposal #{$proposal['id']}.)";

        return array_filter($overrides, fn ($v) => $v !== null) + [
            'title' => Str::limit((string) $proposal['title'], 157),
            'summary' => Str::limit((string) $proposal['problem'], 397),
            'body' => Str::limit($body, 7997),
            'kind' => $defaults['kind'] ?? 'decision',
            'min_tier_rank' => $defaults['min_tier_rank'] ?? 1,
            'quorum' => $defaults['quorum'] ?? 10,
            'pass_threshold' => $defaults['pass_threshold'] ?? 50,
            'show_results' => $defaults['show_results'] ?? 'after_close',
            'closes_at' => now()->addDays((int) ($defaults['voting_days'] ?? 14))->format('Y-m-d H:i:s'),
        ];
    }
}
