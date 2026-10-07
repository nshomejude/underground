<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

/** Creates or replaces a budget for an account (code prefix) and/or a project in a year. Returns its id. */
final readonly class SetBudget
{
    public function __construct(
        public int $actorId,
        public int $year,
        public string $label,
        public int $amountMinor,
        public ?string $accountCode = null,
        public ?int $projectId = null,
        public string $currency = 'XAF',
    ) {}
}
