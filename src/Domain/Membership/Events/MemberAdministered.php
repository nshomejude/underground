<?php

declare(strict_types=1);

namespace Domain\Membership\Events;

use Shared\Events\BaseDomainEvent;

/**
 * Outbox event for a staff action on a member record (standing change,
 * internal note, account manager, notice). The concrete action is the event
 * type; the aggregate id is the application reference.
 */
final class MemberAdministered extends BaseDomainEvent
{
    public const STANDING_CHANGED = 'membership.member.standing_changed.v1';

    public const NOTE_ADDED = 'membership.member.note_added.v1';

    public const ACCOUNT_MANAGER_ASSIGNED = 'membership.member.account_manager_assigned.v1';

    public const NOTICE_SENT = 'membership.member.notice_sent.v1';

    /** @param array<string, mixed> $payload */
    public function __construct(private readonly string $eventType, string $reference, ?string $actorId, array $payload = [])
    {
        parent::__construct($reference, $actorId, $payload);
    }

    public function type(): string
    {
        return $this->eventType;
    }

    public function aggregateType(): string
    {
        return 'membership_application';
    }
}
