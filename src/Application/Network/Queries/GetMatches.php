<?php

declare(strict_types=1);

namespace Application\Network\Queries;

/** The best matches for a member, highest score first. */
final readonly class GetMatches
{
    public function __construct(public int $viewerId, public int $limit = 24) {}
}
