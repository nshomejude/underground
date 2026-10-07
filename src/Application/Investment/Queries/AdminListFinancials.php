<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

/** Staff list of submitted reports, filtered by year and status (drafts are private to the company). */
final readonly class AdminListFinancials
{
    public function __construct(
        public int $actorId,
        public ?int $year = null,
        public ?string $status = null,
    ) {}
}
