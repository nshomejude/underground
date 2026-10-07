<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

/**
 * A member logs a deal with someone they are connected to (or who answered
 * one of the two members' opportunities). The handler returns the deal id.
 */
final readonly class CreateDeal
{
    public function __construct(
        public int $ownerId,
        public string $counterpartySlug,
        public string $title,
        public ?int $valueMinor = null,
        public string $currency = 'XAF',
        public ?int $opportunityId = null,
        public string $stage = 'lead',
    ) {}
}
