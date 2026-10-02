<?php

declare(strict_types=1);

namespace Domain\Plans;

/** A membership plan as the change-request rules see it. */
final readonly class Plan
{
    public function __construct(
        public int $id,
        public string $name,
        public string $tierSlug,
        public int $rank,
        public bool $isActive,
        public ?int $priceCents,
        public ?int $priceMaxCents,
        public string $currency,
        public string $billingInterval,
    ) {}

    /** True when staff have set a real price (otherwise pricing is by application). */
    public function hasPrice(): bool
    {
        return $this->priceCents !== null && $this->billingInterval !== 'by_invitation';
    }
}
