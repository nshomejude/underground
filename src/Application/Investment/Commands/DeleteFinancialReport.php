<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/** Deletes a draft that was never submitted (revision 1). Submitted history is never deleted. */
final readonly class DeleteFinancialReport
{
    public function __construct(
        public int $actorId,
        public int $fiscalYear,
    ) {}
}
