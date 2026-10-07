<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

/** Staff remove a schedule that has not produced any invoice yet. */
final readonly class DeleteDuesSchedule
{
    public function __construct(public int $scheduleId) {}
}
