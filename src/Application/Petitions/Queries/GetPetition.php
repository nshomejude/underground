<?php

declare(strict_types=1);

namespace Application\Petitions\Queries;

/**
 * One petition by id or slug, as the viewer may see it: public petitions for everyone, drafts and
 * rejected ones only for their author and admins (others get a 404 rule violation).
 * Returns PetitionView.
 */
final readonly class GetPetition
{
    public function __construct(
        public int|string $key,
        public ?int $viewerId = null,
        public bool $admin = false,
    ) {}
}
