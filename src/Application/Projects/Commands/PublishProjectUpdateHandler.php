<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Projects\Events\ProjectUpdatePublished;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\ProjectUpdate;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class PublishProjectUpdateHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(PublishProjectUpdate $c): int
    {
        $this->access->assertAdmin($c->actorId);
        if (trim($c->title) === '' || trim($c->body) === '') {
            throw RuleViolation::invalid('An update needs a title and a body.', 'title');
        }

        $project = $this->access->managed($c->projectId);
        $update = ProjectUpdate::query()->create([
            'project_id' => $project->id,
            'title' => trim($c->title),
            'body' => trim($c->body),
            'author_id' => $c->actorId,
            'published_at' => now(),
        ]);

        foreach ($c->attachments as $file) {
            $update->attachments()->create($file);
        }

        $payload = ['update_id' => $update->id, 'project_id' => $project->id, 'title' => $update->title];
        $this->audit->record($project->id, $c->actorId, 'update.published', $payload,
            new ProjectUpdatePublished((string) $update->id, (string) $c->actorId, $payload));

        return (int) $update->id;
    }
}
