<?php

declare(strict_types=1);

namespace Shared\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;

/** STAND-IN for the shared core's base event. Replaced by the core's version at merge. */
abstract class BaseDomainEvent implements DomainEvent
{
    private string $uuid;

    private DateTimeImmutable $occurredAt;

    public function __construct()
    {
        $this->uuid = (string) Str::uuid();
        $this->occurredAt = new DateTimeImmutable;
    }

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
