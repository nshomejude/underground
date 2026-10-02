<?php

declare(strict_types=1);

namespace Domain\Governance\Policies;

use Carbon\CarbonInterface;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Domain\Governance\ValueObjects\MemberStanding;
use Domain\Governance\ValueObjects\MotionSnapshot;
use Domain\Governance\ValueObjects\MotionStatus;

/** What a member may do with a motion in its current state. Pure: no database, no clock of its own. */
final class MotionPolicy
{
    public function __construct(private readonly VotingPolicy $voting) {}

    public function canView(MemberStanding $member, MotionSnapshot $motion): bool
    {
        if ($member->isAdmin || $motion->createdBy === $member->userId) {
            return true;
        }

        if ($motion->isDraft()) {
            return false;
        }

        if ($motion->isCancelled() && $motion->publishedAt === null) {
            return false;
        }

        return $this->voting->canVote($member, $motion->minTierRank);
    }

    public function canVote(MemberStanding $member, MotionSnapshot $motion): bool
    {
        return $this->voting->canVoteOnMotion($member, $motion->minTierRank);
    }

    /** Creator may edit a draft, or a published motion nobody has voted on yet. */
    public function canEdit(MemberStanding $member, MotionSnapshot $motion): bool
    {
        if (! ($member->isAdmin || $motion->createdBy === $member->userId)) {
            return false;
        }

        if ($motion->isDraft()) {
            return true;
        }

        return $motion->status === MotionStatus::OPEN && ! $motion->hasVotes;
    }

    public function canCancel(MemberStanding $member, MotionSnapshot $motion): bool
    {
        if (! in_array($motion->status, [MotionStatus::DRAFT, MotionStatus::OPEN], true)) {
            return false;
        }

        if ($member->isAdmin) {
            return true;
        }

        return $motion->createdBy === $member->userId && ! $motion->hasVotes;
    }

    /** Never for anonymous motions: nobody, not even staff, sees who chose what. */
    public function canSeeVoters(MemberStanding $member, MotionSnapshot $motion): bool
    {
        return ! $motion->anonymous && ($member->isAdmin || $motion->createdBy === $member->userId);
    }

    /** Results are sealed until the motion closes, unless it was set to show live. */
    public function resultsVisible(MotionSnapshot $motion): bool
    {
        if ($motion->isDecided()) {
            return true;
        }

        return $motion->status === MotionStatus::OPEN && $motion->showResults === 'live';
    }

    public function canCreate(MemberStanding $member): bool
    {
        return $this->voting->canCreateMotion($member);
    }

    public function assertCanCreate(MemberStanding $member): void
    {
        if (! $this->voting->canCreateMotion($member)) {
            throw MotionRuleViolation::forbidden('You are not permitted to open motions.');
        }
    }

    public function assertCanEdit(MemberStanding $member, MotionSnapshot $motion): void
    {
        if (! $this->canEdit($member, $motion)) {
            throw MotionRuleViolation::forbidden('This motion can no longer be edited because voting has begun.');
        }
    }

    public function assertCanPublish(MemberStanding $member, MotionSnapshot $motion): void
    {
        if (! $motion->isDraft()) {
            throw MotionRuleViolation::conflict('Only a draft can be published.', 'motion-not-draft');
        }

        if (! ($member->isAdmin || $motion->createdBy === $member->userId)) {
            throw MotionRuleViolation::forbidden('You are not permitted to publish this motion.');
        }
    }

    public function assertCanCancel(MemberStanding $member, MotionSnapshot $motion): void
    {
        if (! $this->canCancel($member, $motion)) {
            throw MotionRuleViolation::forbidden('This motion cannot be cancelled.');
        }
    }

    public function assertCanCloseEarly(MemberStanding $member, MotionSnapshot $motion, CarbonInterface $now): void
    {
        if (! $member->isAdmin) {
            throw MotionRuleViolation::forbidden('Only staff administrators can close a motion early.');
        }

        if (! $motion->isOpenNow($now)) {
            throw MotionRuleViolation::conflict('Only a motion that is open for voting can be closed early.', 'motion-not-open');
        }
    }

    /** A vote window runs from one hour to 90 days. */
    public function assertWindow(CarbonInterface $opens, ?CarbonInterface $closes): void
    {
        if ($closes === null || $closes->lt($opens->copy()->addHour())) {
            throw MotionRuleViolation::invalid('Voting must stay open for at least one hour: set a later closing time.', 'motion-window');
        }

        if ($closes->gt($opens->copy()->addDays(90))) {
            throw MotionRuleViolation::invalid('Voting cannot stay open for more than 90 days.', 'motion-window');
        }
    }

    /** The rules a ballot must pass, in the order members see them. */
    public function assertCanCast(MemberStanding $member, MotionSnapshot $motion, string $choice, CarbonInterface $now): void
    {
        if (! $this->canVote($member, $motion)) {
            throw MotionRuleViolation::forbidden('You are not eligible to vote on this motion.', 'vote-not-eligible');
        }

        if ($motion->isScheduled($now) || $motion->isDraft()) {
            throw MotionRuleViolation::conflict('Voting on this motion has not opened yet.', 'vote-not-open-yet');
        }

        if ($motion->isCancelled()) {
            throw MotionRuleViolation::conflict('This motion was cancelled.', 'motion-cancelled');
        }

        if ($motion->status !== MotionStatus::OPEN || $motion->closesAt === null || $motion->closesAt->lte($now)) {
            throw MotionRuleViolation::conflict('Voting on this motion has closed.', 'vote-closed');
        }

        if (! in_array($choice, $motion->choices, true)) {
            throw MotionRuleViolation::invalid('That is not one of the choices on this motion.', 'vote-invalid-choice');
        }
    }

    /** Anonymous ballots keep no comment; others are trimmed to 500 characters. */
    public function ballotComment(MotionSnapshot $motion, ?string $comment): ?string
    {
        if ($motion->anonymous) {
            return null;
        }

        return $comment !== null && trim($comment) !== '' ? mb_substr(trim($comment), 0, 500) : null;
    }

    /** Weighted motions count a vote by tier rank (at least 1); otherwise every vote counts once. */
    public function ballotWeight(MotionSnapshot $motion, MemberStanding $member): int
    {
        return $motion->weighted ? max(1, $member->tierRank) : 1;
    }
}
