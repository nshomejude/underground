<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\ProjectMilestone;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class AddProjectMilestoneHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(AddProjectMilestone $c): int
    {
        $this->access->assertAdmin($c->actorId);
        if (trim($c->title) === '') {
            throw RuleViolation::invalid('Name the milestone.', 'title');
        }

        $project = $this->access->managed($c->projectId);
        $milestone = ProjectMilestone::query()->create([
            'project_id' => $project->id,
            'title' => trim($c->title),
            'due_date' => $c->dueDate,
            'position' => (int) ProjectMilestone::query()->where('project_id', $project->id)->max('position') + 1,
        ]);

        $this->audit->record($project->id, $c->actorId, 'milestone.added', ['milestone_id' => $milestone->id]);

        return (int) $milestone->id;
    }
}
