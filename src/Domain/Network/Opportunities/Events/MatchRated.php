<?php

declare(strict_types=1);

namespace Domain\Network\Opportunities\Events;

/** network.match.rated.v1: a member said whether a suggested match was useful. */
final class MatchRated extends OpportunityEvent
{
    public function __construct(
        public readonly int $feedbackId,
        public readonly int $memberId,
        public readonly string $subjectType,
        public readonly int $subjectId,
        public readonly bool $useful,
        public readonly string $band,
    ) {
        parent::__construct();
    }

    public function type(): string
    {
        return 'network.match.rated.v1';
    }

    public function aggregateType(): string
    {
        return 'match_feedback';
    }

    public function aggregateId(): string
    {
        return (string) $this->feedbackId;
    }

    public function actorId(): ?string
    {
        return (string) $this->memberId;
    }

    public function payload(): array
    {
        return [
            'feedback_id' => (string) $this->feedbackId,
            'member_id' => (string) $this->memberId,
            'subject_type' => $this->subjectType,
            'subject_id' => (string) $this->subjectId,
            'useful' => $this->useful,
            'score_band' => $this->band,
        ];
    }
}
