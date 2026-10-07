<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Projects\Events\ContributionConfirmed;
use Domain\Projects\Events\FundingGoalReached;
use Domain\Projects\Events\ProjectStatusChanged;
use Domain\Projects\ProjectStatus;
use Illuminate\Support\Carbon;
use Infrastructure\Projects\Models\FundedProject;
use Infrastructure\Projects\Models\ProjectContribution;
use Shared\Outbox\Outbox;

/**
 * Confirms the contribution behind a succeeded payment intent. Idempotent: a duplicate
 * event finds the row already confirmed and changes nothing. If no pending row exists
 * (e.g. the payment was started elsewhere), it is created from the payment payload as anonymous.
 * Reaching the goal while fundraising moves the project to funded.
 */
final class ConfirmContributionHandler
{
    public function __construct(private readonly Outbox $outbox) {}

    /** @return bool true if this call confirmed it */
    public function __invoke(ConfirmContribution $c): bool
    {
        $project = FundedProject::query()->whereKey($c->projectId)->lockForUpdate()->first();
        if ($project === null) {
            return false;
        }

        $contribution = ProjectContribution::query()->where('intent_id', $c->intentId)->lockForUpdate()->first()
            ?? ProjectContribution::query()->create([
                'project_id' => $project->id,
                'intent_id' => $c->intentId,
                'member_id' => $c->memberId,
                'is_anonymous' => true,
                'amount_minor' => $c->amountMinor,
                'currency' => $c->currency,
                'source' => 'online',
                'status' => 'pending',
            ]);

        if ($contribution->status === 'confirmed' || (int) $contribution->project_id !== (int) $project->id) {
            return false;
        }

        // The payment is the source of truth for the amount actually collected.
        $contribution->forceFill([
            'status' => 'confirmed',
            'amount_minor' => $c->amountMinor,
            'currency' => $c->currency,
            'confirmed_at' => Carbon::parse($c->confirmedAt),
        ])->save();

        $this->afterConfirmed($project, $contribution);

        return true;
    }

    /** Shared with manual contributions: refresh the cache, emit, auto-advance to funded. */
    public function afterConfirmed(FundedProject $project, ProjectContribution $contribution): void
    {
        $wasReached = $project->cachedFunding()->goalReached();
        $funding = $project->funding();
        $project->forceFill(['raised_minor' => $funding->raisedMinor])->save();

        $this->outbox->record(new ContributionConfirmed((string) $contribution->id, null, [
            'contribution_id' => (string) $contribution->id,
            'project_id' => (int) $project->id,
            'member_id' => $contribution->member_id,
            'amount_minor' => (int) $contribution->amount_minor,
            'currency' => (string) $contribution->currency,
            'intent_id' => $contribution->intent_id,
            'confirmed_at' => $contribution->confirmed_at?->toIso8601String(),
        ]));

        if (! $wasReached && $funding->goalReached()) {
            $this->outbox->record(new FundingGoalReached((string) $project->id, null, [
                'project_id' => (int) $project->id,
                'goal_minor' => $funding->goalMinor,
                'raised_minor' => $funding->raisedMinor,
                'currency' => $funding->currency,
            ]));

            if ($project->status === ProjectStatus::Fundraising) {
                $project->forceFill(['status' => ProjectStatus::Funded])->save();
                $this->outbox->record(new ProjectStatusChanged((string) $project->id, null, [
                    'project_id' => (int) $project->id, 'from' => 'fundraising', 'to' => 'funded', 'actor_id' => null,
                ]));
            }
        }
    }
}
