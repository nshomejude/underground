<?php

declare(strict_types=1);

namespace Shared\Events;

use DateTimeImmutable;

/** STAND-IN for the shared core's contract. Replaced by the core's version at merge. */
interface DomainEvent
{
    public function uuid(): string;

    /** Versioned type name, e.g. "network.connection.accepted.v1". */
    public function type(): string;

    public function occurredAt(): DateTimeImmutable;

    public function aggregateType(): string;

    public function aggregateId(): string;

    public function actorId(): ?string;

    /** @return array<string, mixed> */
    public function payload(): array;
}
