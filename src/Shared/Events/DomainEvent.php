<?php

declare(strict_types=1);

namespace Shared\Events;

/** STAND-IN for the shared core's DomainEvent contract. Replaced at merge. */
interface DomainEvent
{
    public function uuid(): string;

    public function type(): string;

    public function occurredAt(): \DateTimeImmutable;

    public function aggregateType(): string;

    public function aggregateId(): string;

    public function actorId(): ?string;

    /** @return array<string, mixed> */
    public function payload(): array;
}
