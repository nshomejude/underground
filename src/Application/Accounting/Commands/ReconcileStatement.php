<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

/**
 * With $statementLineId and $ledgerLineId: match that pair (manual). Otherwise
 * auto-match every unmatched statement line of $source. Returns the number matched.
 */
final readonly class ReconcileStatement
{
    public function __construct(public int $actorId, public string $source, public ?int $statementLineId = null, public ?int $ledgerLineId = null) {}
}
