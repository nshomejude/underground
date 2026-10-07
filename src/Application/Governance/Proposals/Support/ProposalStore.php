<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Support;

use App\Models\User;
use Domain\Governance\Proposals\Proposal;
use Domain\Governance\Proposals\ProposalRuleViolation;
use Domain\Shared\Contracts\CompanyStanding;
use Domain\Shared\Contracts\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Infrastructure\Governance\Proposals\Models\ProposalEventRecord;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;

/** Loading, locking and auditing proposals for the command handlers, plus the facts about the acting member. */
final class ProposalStore
{
    public function __construct(
        private readonly CompanyStanding $standing,
        private readonly CurrentCompany $company,
    ) {}

    /** Loads a proposal the actor may see (locked for update), or 404s so its existence does not leak. */
    public function visibleForUpdate(int $proposalId, User $actor): ProposalRecord
    {
        $record = ProposalRecord::query()->lockForUpdate()->find($proposalId);

        if ($record === null || ! $record->toDomain()->isVisibleTo((int) $actor->id, (bool) $actor->is_admin)) {
            throw ProposalRuleViolation::notFound();
        }

        return $record;
    }

    public function domain(ProposalRecord $record): Proposal
    {
        return $record->toDomain();
    }

    public function actor(int $userId): User
    {
        $user = User::query()->find($userId);

        if ($user === null) {
            throw ProposalRuleViolation::forbidden('Sign in to take part in proposals.');
        }

        return $user;
    }

    public function admin(int $userId): User
    {
        $user = $this->actor($userId);

        if (! $user->is_admin) {
            throw ProposalRuleViolation::forbidden('Only the secretariat can do this.');
        }

        return $user;
    }

    /** Authoring, co-signing and commenting need a member in good standing (the frozen CompanyStanding contract). */
    public function assertGoodStanding(User $user, string $doing): void
    {
        if (! $user->is_admin && ! $this->standing->isInGoodStanding((int) $user->id)) {
            throw ProposalRuleViolation::forbidden("Only members in good standing can {$doing}.", 'proposal-not-in-good-standing');
        }
    }

    public function companyOf(User $user): ?int
    {
        return $this->company->idFor((int) $user->id);
    }

    public function log(int $proposalId, string $action, ?int $actorId, ?string $note = null): void
    {
        ProposalEventRecord::query()->create([
            'proposal_id' => $proposalId, 'actor_id' => $actorId, 'action' => $action, 'note' => $note, 'created_at' => now(),
        ]);
    }

    /** Supporters needed before a proposal goes to the secretariat: site setting, else config. */
    public function supportThreshold(): int
    {
        $fromSettings = Schema::hasColumn('site_settings', 'proposal_support_threshold')
            ? DB::table('site_settings')->value('proposal_support_threshold')
            : null;

        return max(1, (int) ($fromSettings ?? config('proposals.support_threshold', 10)));
    }
}
