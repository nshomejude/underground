<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Projects\Events\ProjectFundingChanged;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class UpdateProjectFundingHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(UpdateProjectFunding $c): void
    {
        $this->access->assertAdmin($c->actorId);

        if ($c->fundingGoalMinor !== null && $c->fundingGoalMinor < 0) {
            throw RuleViolation::invalid('The funding goal cannot be negative.', 'funding_goal_minor');
        }
        if ($c->startDate !== null && $c->endDate !== null && $c->endDate < $c->startDate) {
            throw RuleViolation::invalid('The end date must be on or after the start date.', 'end_date');
        }

        $project = $this->access->managed($c->projectId, lock: true);
        $project->forceFill([
            'funding_goal_minor' => $c->fundingGoalMinor,
            'currency' => strtoupper($c->currency),
            'start_date' => $c->startDate,
            'end_date' => $c->endDate,
            'region' => $c->region,
            'summary' => $c->summary,
            'is_public' => $c->isPublic,
        ])->save();

        $details = [
            'project_id' => $project->id,
            'funding_goal_minor' => $c->fundingGoalMinor,
            'currency' => $project->currency,
            'is_public' => $c->isPublic,
        ];
        $this->audit->record($project->id, $c->actorId, 'funding.updated', $details,
            new ProjectFundingChanged((string) $project->id, (string) $c->actorId, $details));
    }
}
