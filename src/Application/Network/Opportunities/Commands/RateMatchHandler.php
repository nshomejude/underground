<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

use App\Models\MemberProfile;
use App\Models\User;
use Application\Network\Opportunities\Support\OpportunityAccess;
use Application\Network\Opportunities\Support\OpportunityMatching;
use Application\Network\Opportunities\Support\PairRelations;
use Application\Network\Support\MatchRanker;
use Application\Network\Support\ViewerStatus;
use Domain\Network\Connections\ConnectionTargets;
use Domain\Network\Opportunities\Events\MatchRated;
use Domain\Network\Opportunities\ScoreBand;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\MatchFeedbackRecord;
use Shared\Outbox\Outbox;

final class RateMatchHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly ConnectionTargets $targets,
        private readonly PairRelations $pairs,
        private readonly MatchRanker $ranker,
        private readonly OpportunityAccess $opportunities,
        private readonly OpportunityMatching $matching,
        private readonly ScoreBand $bands,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(RateMatch $command): int
    {
        $this->viewers->requireNetworkAccess($command->raterId);
        $mine = MemberProfile::query()->where('user_id', $command->raterId)->first();

        [$subjectId, $score] = match ($command->subjectType) {
            'member' => $this->member($command->raterId, $command->subject, $mine),
            'opportunity' => $this->opportunity($command->raterId, $command->subject, $mine),
            default => throw RuleViolation::invalid('Rate a member or an opportunity.', 'subject_type'),
        };

        $band = $this->bands->of($score);
        $reasons = array_values(array_intersect(array_unique($command->reasons), RateMatch::REASONS));

        $feedback = MatchFeedbackRecord::query()->updateOrCreate(
            ['rater_id' => $command->raterId, 'subject_type' => $command->subjectType, 'subject_id' => $subjectId],
            ['useful' => $command->useful, 'reasons' => $reasons, 'score' => $score, 'score_band' => $band],
        );

        $this->outbox->record(new MatchRated((int) $feedback->id, $command->raterId, $command->subjectType, $subjectId, $command->useful, $band));

        return (int) $feedback->id;
    }

    /** @return array{0: int, 1: ?int} */
    private function member(int $raterId, string $slug, ?MemberProfile $mine): array
    {
        $target = $this->targets->resolve($raterId, $slug)->userId;
        if ($target === $raterId || $this->pairs->blocked($raterId, $target)) {
            throw RuleViolation::notFound('Member not found.');
        }

        $theirs = MemberProfile::query()->with('user')->where('user_id', $target)->first();
        $score = $mine !== null && $theirs !== null
            ? $this->ranker->between(User::query()->findOrFail($raterId), $mine, $theirs)['score']
            : null;

        return [$target, $score];
    }

    /** @return array{0: int, 1: ?int} */
    private function opportunity(int $raterId, string $id, ?MemberProfile $mine): array
    {
        if (! ctype_digit($id)) {
            throw RuleViolation::notFound('Opportunity not found.');
        }

        $record = $this->opportunities->viewable($raterId, (int) $id);
        if ((int) $record->member_id === $raterId) {
            throw RuleViolation::invalid('You cannot rate your own opportunity.', 'subject');
        }

        return [(int) $record->id, $this->matching->score($record, $mine)['score']];
    }
}
