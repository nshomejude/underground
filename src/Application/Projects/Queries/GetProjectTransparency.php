<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

/** Everything the public transparency page shows. 404 for drafts and private projects. */
final readonly class GetProjectTransparency
{
    public function __construct(public string $project) {}
}
