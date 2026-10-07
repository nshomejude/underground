<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

/** Planned vs actual beneficiaries; named companies only with their consent. */
final readonly class GetProjectBeneficiaries
{
    public function __construct(public string $project) {}
}
