<?php

declare(strict_types=1);

namespace Domain\Benefits\Events;

use Shared\Events\BaseDomainEvent;

/**
 * Admin audit events: benefits.benefit.{created|updated|status_changed}.v1 and
 * benefits.partner.{created|updated}.v1. Payload: the subject id, the action and the changed fields.
 */
final class BenefitChanged extends BaseDomainEvent
{
    private string $eventType;

    private string $aggregate;

    /** @param array<string, mixed> $changes */
    public static function of(string $subject, string $action, int $subjectId, ?int $actorId, array $changes = []): self
    {
        $event = new self((string) $subjectId, $actorId === null ? null : (string) $actorId, [
            $subject.'_id' => (string) $subjectId,
            'action' => $action,
            'changes' => $changes,
        ]);
        $event->eventType = "benefits.{$subject}.{$action}.v1";
        $event->aggregate = $subject === 'partner' ? 'benefit_partner' : 'benefit';

        return $event;
    }

    public function type(): string
    {
        return $this->eventType;
    }

    public function aggregateType(): string
    {
        return $this->aggregate;
    }
}
