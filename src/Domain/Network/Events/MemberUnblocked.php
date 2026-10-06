<?php

declare(strict_types=1);

namespace Domain\Network\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;
use Shared\Events\DomainEvent;

/** network.member.unblocked.v1: the blocker lifted a block. Internal only; never offered as a webhook. */
final class MemberUnblocked implements DomainEvent
{
    private readonly string $uuid;

    private readonly DateTimeImmutable $occurredAt;

    public function __construct(
        public readonly int $connectionId,
        public readonly int $blockerId,
        public readonly int $blockedId,
    ) {
        $this->uuid = (string) Str::uuid();
        $this->occurredAt = new DateTimeImmutable;
    }

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function type(): string
    {
        return 'network.member.unblocked.v1';
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function aggregateType(): string
    {
        return 'connection';
    }

    public function aggregateId(): string
    {
        return (string) $this->connectionId;
    }

    public function actorId(): ?string
    {
        return (string) $this->blockerId;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'connection_id' => $this->connectionId,
            'blocker_id' => $this->blockerId,
            'blocked_id' => $this->blockedId,
        ];
    }
}
