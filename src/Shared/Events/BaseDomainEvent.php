<?php

declare(strict_types=1);

namespace Shared\Events;

use Illuminate\Support\Str;

/** STAND-IN for the shared core's abstract event base. Replaced at merge. */
abstract class BaseDomainEvent implements DomainEvent
{
    private readonly string $uuid;

    private readonly \DateTimeImmutable $occurredAt;

    public function __construct()
    {
        $this->uuid = (string) Str::uuid();
        $this->occurredAt = new \DateTimeImmutable;
    }

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
