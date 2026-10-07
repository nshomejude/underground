<?php

declare(strict_types=1);

namespace Application\Membership\Actions;

use Domain\Membership\Entities\MembershipApplication;
use Domain\Membership\Repositories\MembershipApplicationRepository;
use Domain\Membership\Repositories\MembershipTierRepository;
use Domain\Shared\Exceptions\DomainException;
use Domain\Shared\ValueObjects\Slug;

/**
 * Staff assign (or change) the membership tier of an application or member —
 * any tier, including those closed to public applications (Honorary/Special).
 * Returns the application as stored with its new tier.
 */
final readonly class AssignMembershipTier
{
    public function __construct(
        private MembershipTierRepository $tiers,
        private MembershipApplicationRepository $applications,
    ) {}

    public function __invoke(MembershipApplication $application, Slug $tier): MembershipApplication
    {
        if ($this->tiers->findBySlug($tier) === null) {
            throw new DomainException(sprintf('"%s" is not a membership tier FECAPME extends.', $tier->value));
        }

        if ($application->tier->value === $tier->value) {
            return $application;
        }

        $updated = $application->withTier($tier);
        $this->applications->save($updated);

        return $updated;
    }
}
