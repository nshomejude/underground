<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

/** A member posts a B2B opportunity. The handler returns the new opportunity id. */
final readonly class CreateOpportunity
{
    /**
     * @param  list<string>  $sectors
     * @param  list<string>  $wantedRoles
     */
    public function __construct(
        public int $memberId,
        public string $type,
        public string $title,
        public string $description,
        public array $sectors,
        public array $wantedRoles = [],
        public ?string $region = null,
        public ?int $valueMinMinor = null,
        public ?int $valueMaxMinor = null,
        public string $currency = 'XAF',
        public ?string $deadline = null,
        public string $visibility = 'members',
    ) {}
}
