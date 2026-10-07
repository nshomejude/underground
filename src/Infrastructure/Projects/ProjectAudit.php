<?php

declare(strict_types=1);

namespace Infrastructure\Projects;

use Infrastructure\Projects\Models\ProjectHistory;
use Shared\Events\DomainEvent;
use Shared\Outbox\Outbox;

/** Every admin mutation: a history row plus its domain event, in the caller's transaction. */
final class ProjectAudit
{
    public function __construct(private readonly Outbox $outbox) {}

    /** @param array<string, mixed> $details */
    public function record(int $projectId, ?int $actorId, string $action, array $details, ?DomainEvent $event = null): void
    {
        ProjectHistory::query()->create([
            'project_id' => $projectId,
            'actor_id' => $actorId,
            'action' => $action,
            'details' => $details,
            'created_at' => now(),
        ]);

        if ($event !== null) {
            $this->outbox->record($event);
        }
    }
}
