<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

/** Staff review queue, optionally filtered by status. */
final readonly class ListPlanChangeRequests
{
    public function __construct(public ?string $status = 'pending') {}
}
