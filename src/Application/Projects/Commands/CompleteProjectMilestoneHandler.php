<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\ProjectMilestone;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class CompleteProjectMilestoneHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(CompleteProjectMilestone $c): void
    {
        $this->access->assertAdmin($c->actorId);

        $milestone = ProjectMilestone::query()->whereKey($c->milestoneId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('Milestone not found.');
        if ($milestone->completed_at !== null) {
            return;
        }

        $milestone->forceFill(['completed_at' => now()])->save();
        $this->audit->record((int) $milestone->project_id, $c->actorId, 'milestone.completed', ['milestone_id' => $milestone->id]);
    }
}
