<?php

declare(strict_types=1);

namespace Application\Accounting\Queries;

/**
 * Cursor-paginated finance lists: 'entries' (filters: journal, from, to, source_type),
 * 'accounts', 'documents' (filter: kind), 'statement-lines' (filters: source, unmatched),
 * 'budgets' (filter: year), 'periods', 'audit'.
 */
final readonly class ListLedger
{
    /** @param array<string, mixed> $filters */
    public function __construct(
        public ?int $actorId,
        public string $resource,
        public array $filters = [],
        public ?string $cursor = null,
        public ?int $limit = null,
    ) {}
}
