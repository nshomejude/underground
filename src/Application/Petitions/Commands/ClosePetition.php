<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

/**
 * Closes an open petition and decides its outcome against the goal; on success the record
 * certificate is issued. $actorId is null when the scheduler closes it at the deadline;
 * $onlyIfDue makes the scheduler path a no-op for petitions not yet past their deadline.
 * Returns the outcome ("succeeded"|"failed"), or null when nothing was closed.
 */
final readonly class ClosePetition
{
    public function __construct(
        public int $petitionId,
        public ?int $actorId = null,
        public bool $onlyIfDue = false,
    ) {}
}
