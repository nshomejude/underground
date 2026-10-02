<?php

declare(strict_types=1);

namespace Application\Network\Queries;

/** Staff moderation overview of connections and requests (read only). */
final readonly class AdminListConnections
{
    public function __construct(public ?string $status = null, public int $page = 1) {}
}
