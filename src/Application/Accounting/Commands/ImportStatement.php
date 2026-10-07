<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

/**
 * Imports a bank / provider statement: CSV with a header row
 * `date,reference,description,amount[,currency]`, amount signed in minor units
 * (positive = money in). Lines already imported (same source + reference) are
 * skipped; then unmatched lines are auto-reconciled.
 * Returns ['imported' => int, 'skipped' => int, 'matched' => int].
 */
final readonly class ImportStatement
{
    public function __construct(public int $actorId, public string $source, public string $csv) {}
}
