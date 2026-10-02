<?php

declare(strict_types=1);

namespace Application\Network\Commands;

/** The requester takes back a pending request. */
final readonly class WithdrawConnection
{
    public function __construct(public int $connectionId, public int $actorId) {}
}
