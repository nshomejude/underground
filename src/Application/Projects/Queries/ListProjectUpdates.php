<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

/** Published updates/reports, newest first. */
final readonly class ListProjectUpdates
{
    public function __construct(public string $project, public ?string $cursor = null, public ?int $limit = null) {}
}
