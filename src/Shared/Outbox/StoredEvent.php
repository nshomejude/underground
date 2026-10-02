<?php

declare(strict_types=1);

namespace Shared\Outbox;

use DateTimeImmutable;
use Shared\Events\DomainEvent;

/** A domain event as read back from outbox_events (what listeners receive). */
final class StoredEvent implements DomainEvent
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        private readonly string $uuid,
        private readonly string $type,
        private readonly int $version,
        private readonly string $aggregateType,
        private readonly string $aggregateId,
        private readonly ?string $actorId,
        private readonly array $payload,
        private readonly DateTimeImmutable $occurredAt,
    ) {}

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function aggregateType(): string
    {
        return $this->aggregateType;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }

    public function actorId(): ?string
    {
        return $this->actorId;
    }

    public function payload(): array
    {
        return $this->payload;
    }
}
