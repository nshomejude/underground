<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Projects\Catalog;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\ProjectContribution;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class RecordManualContributionHandler
{
    public function __construct(
        private readonly ProjectsAccess $access,
        private readonly ProjectAudit $audit,
        private readonly ConfirmContributionHandler $confirmations,
    ) {}

    public function __invoke(RecordManualContribution $c): int
    {
        $this->access->assertFinance($c->actorId);

        if ($c->amountMinor <= 0) {
            throw RuleViolation::invalid('The amount must be positive.', 'amount_minor');
        }
        if (! in_array($c->source, Catalog::CONTRIBUTION_SOURCES, true) || $c->source === 'online') {
            throw RuleViolation::invalid('Manual contributions are recorded as manual or grant.', 'source');
        }

        $project = $this->access->managed($c->projectId, lock: true);

        $contribution = ProjectContribution::query()->create([
            'project_id' => $project->id,
            'display_name' => $c->anonymous ? null : (trim((string) $c->displayName) ?: null),
            'is_anonymous' => $c->anonymous || trim((string) $c->displayName) === '',
            'amount_minor' => $c->amountMinor,
            'currency' => $project->currency,
            'source' => $c->source,
            'status' => 'confirmed',
            'confirmed_at' => now(),
        ]);

        $this->audit->record($project->id, $c->actorId, 'contribution.recorded', [
            'contribution_id' => $contribution->id, 'amount_minor' => $c->amountMinor, 'source' => $c->source,
        ]);
        $this->confirmations->afterConfirmed($project, $contribution->fresh());

        return (int) $contribution->id;
    }
}
