<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Admin: a named beneficiary company, shown publicly only with consent. */
final readonly class AddNamedBeneficiary
{
    public function __construct(
        public int $actorId,
        public int $projectId,
        public string $name,
        public ?int $companyId,
        public ?string $region,
        public bool $consentPublic,
    ) {}
}
