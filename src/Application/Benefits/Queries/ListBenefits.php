<?php

declare(strict_types=1);

namespace Application\Benefits\Queries;

/**
 * The open benefit catalogue for a member, each with its eligibility.
 * $withinTier keeps only benefits the member's tier includes (the API "eligible" list).
 */
final readonly class ListBenefits
{
    public function __construct(
        public int $memberId,
        public ?string $category = null,
        public ?string $cursor = null,
        public ?int $limit = null,
        public bool $withinTier = false,
    ) {}
}
