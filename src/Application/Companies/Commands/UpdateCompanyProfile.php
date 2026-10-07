<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

/** Changes any subset of the profile fields and, when given, replaces the sectors. */
final readonly class UpdateCompanyProfile
{
    /**
     * @param  array<string, mixed>  $changes  CompanyProfile fields present in the request
     * @param  list<string>|null  $sectors  sector slugs (first is primary); null leaves them alone
     */
    public function __construct(
        public int $companyId,
        public int $actorId,
        public array $changes,
        public ?array $sectors = null,
    ) {}
}
