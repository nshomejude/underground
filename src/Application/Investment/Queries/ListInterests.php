<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

/**
 * With an opportunity id: every interest in that round (company managers and staff only).
 * Without: the viewer's own interests as an investor.
 */
final readonly class ListInterests
{
    public function __construct(
        public int $viewerId,
        public ?int $opportunityId = null,
    ) {}
}
