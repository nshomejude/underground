<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

/** Result summaries for the CSV export: never individual ballots. Returns Collection<Motion>. */
final readonly class ExportMotions
{
    /** @param array<string, mixed> $filters */
    public function __construct(public array $filters = []) {}
}
