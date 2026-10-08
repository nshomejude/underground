<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Application\Payments\Commands\InitiatePayment;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\FundedProject;
use Infrastructure\Projects\Models\ProjectContribution;
use Shared\Bus\CommandBus;

/**
 * Creates (or reuses, for the same idempotency key) a pending contribution and the payment
 * intent behind it. Raised totals only change when the payment succeeds (ConfirmContribution).
 */
final class ContributeToProjectHandler
{
    public function __construct(private readonly CommandBus $bus) {}

    public function __invoke(ContributeToProject $c): string
    {
        $project = FundedProject::query()->visible()->whereKey($c->projectId)->first()
            ?? throw RuleViolation::notFound('Project not found.');

        if (! $project->status->acceptsContributions()) {
            throw RuleViolation::conflict('This project is not accepting contributions.');
        }

        $min = (int) config('projects.min_contribution_minor', 500);
        $max = (int) config('projects.max_contribution_minor', 50_000_000);
        if ($c->amountMinor < $min || $c->amountMinor > $max) {
            throw RuleViolation::invalid(sprintf('The amount must be between %d and %d %s.', $min, $max, $project->currency), 'amount_minor');
        }

        // Unauthenticated contributions above the threshold need a signed-in member (M2).
        $guestMax = (int) config('projects.guest_max_contribution_minor', 50_000);
        if ($c->payerUserId === null && $c->amountMinor > $guestMax) {
            throw RuleViolation::invalid(sprintf('Sign in to contribute more than %d %s.', $guestMax, $project->currency), 'amount_minor');
        }

        $displayName = $c->anonymous ? null : (trim((string) $c->displayName) ?: null);
        if (! $c->anonymous && $displayName === null) {
            throw RuleViolation::invalid('Give a display name, or contribute anonymously.', 'display_name');
        }

        $intentId = (string) $this->bus->dispatch(new InitiatePayment(
            purpose: 'project_contribution',
            payableType: 'project',
            payableId: (string) $project->id,
            payerUserId: $c->payerUserId,
            amountMinor: $c->amountMinor,
            currency: (string) $project->currency,
            channel: $c->channel,
            msisdn: $c->msisdn,
            idempotencyKey: 'project-contribution:'.$c->idempotencyKey,
            description: 'Contribution: '.$project->title,
        ));

        ProjectContribution::query()->firstOrCreate(['intent_id' => $intentId], [
            'project_id' => $project->id,
            'member_id' => $c->payerUserId,
            'display_name' => $displayName,
            'is_anonymous' => $c->anonymous,
            'amount_minor' => $c->amountMinor,
            'currency' => $project->currency,
            'source' => 'online',
            'status' => 'pending',
        ]);

        return $intentId;
    }
}
