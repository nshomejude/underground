<?php

declare(strict_types=1);

namespace Application\Network\Commands;

/** The addressee accepts or declines a pending request. */
final readonly class RespondToConnection
{
    public function __construct(public int $connectionId, public int $actorId, public bool $accept) {}
}
