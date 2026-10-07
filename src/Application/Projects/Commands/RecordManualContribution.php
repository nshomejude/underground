<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Finance admin: record an offline contribution or grant (immutable once recorded). */
final readonly class RecordManualContribution
{
    public function __construct(
        public int $actorId,
        public int $projectId,
        public int $amountMinor,
        public string $source,
        public ?string $displayName,
        public bool $anonymous,
    ) {}
}
