<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

/** Finance staff close a reconciliation exception with a note on what was done. */
final readonly class ResolveReconciliationException
{
    public function __construct(
        public int $exceptionId,
        public int $actorId,
        public string $note,
    ) {}
}
