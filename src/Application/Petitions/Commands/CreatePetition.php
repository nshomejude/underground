<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

/** A member in good standing submits a petition; it waits for moderation (status draft). Returns the id. */
final readonly class CreatePetition
{
    public function __construct(
        public int $actorId,
        public string $title,
        public string $summary,
        public string $demands,
        public string $targetAuthority,
        public ?string $category,
        public int $signatureGoal,
        /** ISO-8601 date-time. */
        public string $closesAt,
    ) {}
}
