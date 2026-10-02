<?php

declare(strict_types=1);

namespace Application\Network\Queries;

/** The connections hub: accepted connections, requests received and sent, and blocked members. */
final readonly class ListMyConnections
{
    public function __construct(public int $viewerId) {}
}
