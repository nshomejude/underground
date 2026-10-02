<?php

declare(strict_types=1);

namespace Application\Network\Queries;

/** The member's connections as an API list: filtered by view, newest first, cursor paginated. */
final readonly class ListConnections
{
    /** @param  'accepted'|'received'|'sent'|'blocked'  $view */
    public function __construct(
        public int $viewerId,
        public string $view = 'accepted',
        public ?string $cursor = null,
        public int $limit = 25,
    ) {}
}
