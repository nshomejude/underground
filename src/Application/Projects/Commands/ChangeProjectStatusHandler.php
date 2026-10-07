<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Projects\Events\ProjectStatusChanged;
use Domain\Projects\ProjectStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class ChangeProjectStatusHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(ChangeProjectStatus $c): void
    {
        $this->access->assertAdmin($c->actorId);

        $to = ProjectStatus::tryFrom($c->to) ?? throw RuleViolation::invalid('Unknown project status.', 'status');
        $project = $this->access->managed($c->projectId, lock: true);
        $from = $project->status;
        $from->assertCanTransitionTo($to);

        if ($to === ProjectStatus::Fundraising && ($project->funding_goal_minor ?? 0) <= 0) {
            throw RuleViolation::invalid('Set a funding goal before opening fundraising.', 'funding_goal_minor');
        }

        $project->forceFill(['status' => $to])->save();

        $payload = ['project_id' => $project->id, 'from' => $from->value, 'to' => $to->value, 'actor_id' => $c->actorId];
        $this->audit->record($project->id, $c->actorId, 'status.changed', $payload,
            new ProjectStatusChanged((string) $project->id, (string) $c->actorId, $payload));
    }
}
