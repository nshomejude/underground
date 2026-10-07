<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/** The company accepts (grant) or declines an investor's data-room request, or revokes a grant. */
final readonly class DecideDataRoomAccess
{
    public function __construct(
        public int $interestId,
        public int $actorId,
        public bool $grant,
    ) {}
}
