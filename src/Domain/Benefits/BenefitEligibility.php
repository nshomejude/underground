<?php

declare(strict_types=1);

namespace Domain\Benefits;

use DateTimeImmutable;

/**
 * Decides whether a member may claim a benefit: the benefit must be open, the
 * member's tier high enough, their standing good (when the benefit asks), and
 * neither the per-member nor the total cap reached. The first failing rule wins.
 */
final class BenefitEligibility
{
    public function assess(
        BenefitTerms $benefit,
        int $tierRank,
        bool $inGoodStanding,
        int $claimedByMember,
        DateTimeImmutable $now,
    ): Eligibility {
        if ($tierRank < 1) {
            return Eligibility::no('not_member', 'Benefits are for approved FECAPME members.');
        }

        if (! $benefit->isOpenAt($now)) {
            return Eligibility::no('not_available', 'This benefit is not available right now.');
        }

        if ($tierRank < $benefit->minTierRank) {
            return Eligibility::no('tier', 'Your membership tier does not include this benefit.');
        }

        if ($benefit->requiresGoodStanding && ! $inGoodStanding) {
            return Eligibility::no('standing', 'Your membership must be in good standing to claim this benefit.');
        }

        if ($benefit->perMemberLimit !== null && $claimedByMember >= $benefit->perMemberLimit) {
            return Eligibility::no('member_limit', 'You have already claimed this benefit the maximum number of times.');
        }

        if ($benefit->remaining() === 0) {
            return Eligibility::no('sold_out', 'All vouchers for this benefit have been claimed.');
        }

        return Eligibility::yes();
    }
}
