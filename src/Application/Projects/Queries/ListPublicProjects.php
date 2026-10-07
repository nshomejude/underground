<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

/** Public, non-draft projects with cached funding figures (cursor-paginated by id). */
final readonly class ListPublicProjects
{
    public function __construct(public ?string $cursor = null, public ?int $limit = null) {}
}
