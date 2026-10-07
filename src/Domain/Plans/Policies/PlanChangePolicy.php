<?php

declare(strict_types=1);

namespace Domain\Plans\Policies;

use Domain\Plans\Plan;
use Domain\Shared\Exceptions\RuleViolation;

/** Who may ask to move to which plan, and at what annual fee. */
final class PlanChangePolicy
{
    /**
     * Checks a request and returns the amount to record (null when the plan has no price).
     *
     * @throws RuleViolation
     */
    public function assertCanRequest(int $currentRank, Plan $target, bool $hasPendingRequest, ?int $amountCents, ?string $currentTierSlug = null): ?int
    {
        if ($currentRank === 0) {
            throw RuleViolation::forbidden('Only approved members can request a plan change.', 'plan_id');
        }

        if (! $target->isActive) {
            throw RuleViolation::invalid('That plan is not available.', 'plan_id');
        }

        if ($currentTierSlug !== null ? $target->tierSlug === $currentTierSlug : $target->rank === $currentRank) {
            throw RuleViolation::invalid('That is already your plan.', 'plan_id');
        }

        // Several categories share an access level; moving sideways is a staff decision.
        if ($target->rank === $currentRank) {
            throw RuleViolation::invalid('Moving to another category at the same level is handled by our team. Please contact us.', 'plan_id');
        }

        if ($target->rank < $currentRank) {
            throw RuleViolation::invalid('Downgrades are handled by our team. Please contact us.', 'plan_id');
        }

        if ($hasPendingRequest) {
            throw RuleViolation::conflict('You already have a plan request awaiting review. Withdraw it before sending another.', 'plan_id');
        }

        if (! $target->hasPrice()) {
            return null;
        }

        $min = (int) $target->priceCents;
        $max = $target->priceMaxCents ?? $min;
        $amountCents ??= $min;

        if ($amountCents < $min || $amountCents > $max) {
            throw RuleViolation::invalid('The annual fee for '.$target->name.' is between '.$target->currency.' '.number_format($min / 100).' and '.number_format($max / 100).'.', 'amount');
        }

        return $amountCents;
    }
}
