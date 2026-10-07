<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

/**
 * A user registers the company they act for and becomes its owner.
 * Staff admins may register on behalf of another user (ownerUserId).
 */
final readonly class RegisterCompany
{
    /**
     * @param  array<string, mixed>  $profile  CompanyProfile fields
     * @param  list<string>  $sectors  sector slugs; the first is primary
     */
    public function __construct(
        public int $actorId,
        public array $profile,
        public array $sectors = [],
        public ?int $ownerUserId = null,
        public string $status = 'active',
    ) {}
}
