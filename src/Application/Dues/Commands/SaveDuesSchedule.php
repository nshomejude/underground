<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

/** Staff create (id null) or update the dues of a tier for a year. Handler returns the schedule id. */
final readonly class SaveDuesSchedule
{
    public function __construct(
        public ?int $scheduleId,
        public string $tierSlug,
        public int $year,
        public int $amountMinor,
        public string $currency,
        /** Y-m-d */
        public string $dueDate,
        public int $graceDays,
    ) {}
}
