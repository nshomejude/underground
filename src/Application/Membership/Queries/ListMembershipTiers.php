<?php

declare(strict_types=1);

namespace Application\Membership\Queries;

use Domain\Membership\Entities\MembershipTier;
use Domain\Membership\Repositories\MembershipTierRepository;
use Domain\Shared\ValueObjects\Slug;

final readonly class ListMembershipTiers
{
    public function __construct(private MembershipTierRepository $tiers) {}

    /** @return list<MembershipTier> */
    public function __invoke(): array
    {
        return $this->tiers->all();
    }

    /** @return list<MembershipTier> the tiers offered on the public apply pages */
    public function selfApplicable(): array
    {
        return $this->tiers->selfApplicable();
    }

    /** A tier the public may apply for, or null (unknown or admin-assigned only). */
    public function applicableBySlug(string $slug): ?MembershipTier
    {
        $tier = $this->bySlug($slug);

        return $tier !== null && $tier->selfApply ? $tier : null;
    }

    public function bySlug(string $slug): ?MembershipTier
    {
        return $this->tiers->findBySlug(Slug::fromString($slug));
    }
}
