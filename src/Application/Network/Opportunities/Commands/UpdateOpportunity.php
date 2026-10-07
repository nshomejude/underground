<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

/**
 * The owner edits an open opportunity. Only the keys present in `$changes` are
 * applied (title, description, sectors, wanted_roles, region, value_min_minor,
 * value_max_minor, currency, deadline, visibility).
 */
final readonly class UpdateOpportunity
{
    /** @param  array<string, mixed>  $changes */
    public function __construct(
        public int $opportunityId,
        public int $actorId,
        public array $changes,
    ) {}
}
