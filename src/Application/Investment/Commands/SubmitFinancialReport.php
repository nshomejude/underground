<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

final readonly class SubmitFinancialReport
{
    public function __construct(
        public int $actorId,
        public int $fiscalYear,
    ) {}
}
