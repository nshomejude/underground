<?php

declare(strict_types=1);

namespace Application\Network\Commands;

/** Either side ends an accepted connection. */
final readonly class RemoveConnection
{
    public function __construct(public int $connectionId, public int $actorId) {}
}
