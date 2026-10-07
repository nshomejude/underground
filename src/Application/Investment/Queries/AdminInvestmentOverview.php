<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

/** Staff moderation view: every round (any status), investor applications and recent data-room activity. */
final readonly class AdminInvestmentOverview
{
    public function __construct(
        public int $actorId,
        public ?string $investorStatus = null,
    ) {}
}
