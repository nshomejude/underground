<?php

declare(strict_types=1);

namespace Application\Petitions\Queries;

/**
 * Public petitions (open, closed, delivered), newest first. With $mine, the viewer's own petitions in
 * any status. With $admin, every petition (moderation queue). Returns the cursor envelope of PetitionModel.
 */
final readonly class ListPetitions
{
    public function __construct(
        public ?int $viewerId = null,
        public ?string $status = null,
        public bool $mine = false,
        public bool $admin = false,
        public ?string $cursor = null,
        public int $limit = 25,
        public ?string $search = null,
    ) {}
}
