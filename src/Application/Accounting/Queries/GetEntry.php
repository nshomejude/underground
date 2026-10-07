<?php

declare(strict_types=1);

namespace Application\Accounting\Queries;

/** One journal entry with its lines, its reversal (if any) and its documents. */
final readonly class GetEntry
{
    public function __construct(public ?int $actorId, public int $entryId) {}
}
