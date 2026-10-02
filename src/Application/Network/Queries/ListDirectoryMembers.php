<?php

declare(strict_types=1);

namespace Application\Network\Queries;

/** The member directory as an API list: filtered, newest first, cursor paginated. */
final readonly class ListDirectoryMembers
{
    /** @param  array{q?: string, sector?: list<string>, role?: string, tier?: string, country?: string, open?: bool, company?: bool}  $filters */
    public function __construct(
        public int $viewerId,
        public array $filters = [],
        public ?string $cursor = null,
        public int $limit = 25,
    ) {}
}
