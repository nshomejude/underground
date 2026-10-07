<?php

declare(strict_types=1);

namespace Application\Network\Queries;

/** The best matches for a member, highest score first. */
final readonly class GetMatches
{
    /** @param  string  $surface  where the matches are shown (impressions are logged per surface) */
    public function __construct(public int $viewerId, public int $limit = 24, public string $surface = 'matches_page') {}
}
