<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/** Staff admin hides (or restores) a round from the investor listing. */
final readonly class ModerateOpportunity
{
    public function __construct(
        public int $opportunityId,
        public int $actorId,
        public bool $hidden,
        public ?string $note = null,
    ) {}
}
