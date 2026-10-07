<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

/** The user's company reports (all years, with revisions) and its revenue trend. Private to the company. */
final readonly class ListMyFinancials
{
    public function __construct(
        public int $userId,
        public ?int $fiscalYear = null,
    ) {}
}
