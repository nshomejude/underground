<?php

declare(strict_types=1);

namespace Application\Fees\Queries;

/** Public fee schedule: registration and membership fee per tier (printing prices are not listed here). */
final readonly class GetFeeSchedule
{
    public function __construct(public ?int $year = null) {}
}
