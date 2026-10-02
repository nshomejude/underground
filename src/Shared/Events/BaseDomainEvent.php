<?php

declare(strict_types=1);

namespace Shared\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;

/**
 * Convenience base: subclasses only declare type() and aggregateType().
 * Payloads are additive-only within a type version.
 */
abstract class BaseDomainEvent implements DomainEvent
{
    private readonly string $uuid;

    private readonly DateTimeImmutable $occurredAt;

    /** @param array<string, mixed> $payload */
    public function __construct(
        private readonly string $aggregateId,
        private readonly ?string $actorId = null,
        private readonly array $payload = [],
        ?string $uuid = null,
        ?DateTimeImmutable $occurredAt = null,
    ) {
        $this->uuid = $uuid ?? (string) Str::uuid();
        $this->occurredAt = $occurredAt ?? new DateTimeImmutable;
    }

    abstract public function type(): string;

    abstract public function aggregateType(): string;

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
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
