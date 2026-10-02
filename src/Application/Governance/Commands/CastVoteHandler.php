<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

use Domain\Governance\Events\VoteCast;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Domain\Governance\Policies\MotionPolicy;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\Services\MemberStandingProvider;
use Shared\Outbox\Outbox;

/**
 * One ballot per member per motion. The motion row is locked while the ballot is checked and stored, so
 * concurrent ballots serialise. Ballot secrecy: on anonymous motions the audit trail and the event name
 * nobody and no choice.
 */
final readonly class CastVoteHandler
{
    public function __construct(
        private MotionRepository $motions,
        private MotionPolicy $policy,
        private MemberStandingProvider $standings,
        private Outbox $outbox,
    ) {}

    public function __invoke(CastVote $command): int
    {
        $motion = $this->motions->snapshot($command->motionId, forUpdate: true) ?? throw MotionRuleViolation::notFound();
        $voter = $this->standings->for($command->userId);

        $this->policy->assertCanCast($voter, $motion, $command->choice, now());

        $comment = $this->policy->ballotComment($motion, $command->comment);
        $weight = $this->policy->ballotWeight($motion, $voter);

        $existing = $this->motions->findVote($motion->id, $voter->userId, forUpdate: true);

        if ($existing !== null) {
            if (! $motion->allowChange) {
                throw MotionRuleViolation::conflict('You have already voted and this motion does not allow changes.', 'vote-already-cast');
            }

            $this->motions->updateVote($existing['id'], $command->choice, $weight, $comment);
            $this->motions->log($motion->id, 'vote_changed', $motion->anonymous ? null : $voter->userId, $motion->anonymous ? [] : ['choice' => $command->choice]);
            $this->outbox->record(new VoteCast($motion->id, $motion->anonymous, $voter->userId, $command->choice, true, $this->motions->countVotes($motion->id)));

            return $existing['id'];
        }

        $voteId = $this->motions->insertVote($motion->id, $voter->userId, $command->choice, $weight, $comment)
            ?? throw MotionRuleViolation::conflict('You have already voted on this motion.', 'vote-already-cast');

        $count = $this->motions->countVotes($motion->id);
        $this->motions->log(
            $motion->id,
            'vote_cast',
            $motion->anonymous ? null : $voter->userId,
            $motion->anonymous ? ['votes_total' => $count] : ['choice' => $command->choice, 'votes_total' => $count],
        );
        $this->outbox->record(new VoteCast($motion->id, $motion->anonymous, $voter->userId, $command->choice, false, $count));

        return $voteId;
    }
}
