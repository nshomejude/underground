<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

/** Closes a month (or, with $month null, every month and the fiscal year). Irreversible. */
final readonly class ClosePeriod
{
    public function __construct(public int $actorId, public int $year, public ?int $month) {}
}
