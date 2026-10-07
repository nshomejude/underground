<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

use Infrastructure\Projects\ProjectsAccess;

final class GetProjectTransparencyHandler
{
    public function __construct(private readonly ProjectsAccess $access) {}

    /** @return array<string, mixed> */
    public function __invoke(GetProjectTransparency $q): array
    {
        return ProjectPresenter::transparency($this->access->visible($q->project));
    }
}
