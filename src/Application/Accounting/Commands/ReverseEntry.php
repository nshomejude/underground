<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

/** Corrects a posted entry by posting its mirror image. Returns the reversal's entry id. */
final readonly class ReverseEntry
{
    public function __construct(public int $actorId, public int $entryId, public string $reason) {}
}
