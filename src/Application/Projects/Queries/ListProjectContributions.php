<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

/** Confirmed contributions, newest first. Anonymous contributors are shown as "Anonymous". */
final readonly class ListProjectContributions
{
    public function __construct(public string $project, public ?string $cursor = null, public ?int $limit = null) {}
}
