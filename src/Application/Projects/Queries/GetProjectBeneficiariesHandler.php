<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

use Infrastructure\Projects\ProjectsAccess;

final class GetProjectBeneficiariesHandler
{
    public function __construct(private readonly ProjectsAccess $access) {}

    /** @return array<string, mixed> */
    public function __invoke(GetProjectBeneficiaries $q): array
    {
        return ProjectPresenter::beneficiaries($this->access->visible($q->project));
    }
}
