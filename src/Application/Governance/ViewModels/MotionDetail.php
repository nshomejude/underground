<?php

declare(strict_types=1);

namespace Application\Governance\ViewModels;

use App\Models\Motion;
use App\Models\Vote;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** A motion as one member sees it: what they voted, what results they may see, what they may do. */
final readonly class MotionDetail
{
    /**
     * @param  array<string, mixed>|null  $tally  null while results are sealed
     * @param  LengthAwarePaginator<int, Vote>  $voters  empty unless the viewer may see voters (never on anonymous motions)
     * @param  list<array<string, mixed>>  $body
     */
    public function __construct(
        public Motion $motion,
        public ?Vote $myVote,
        public ?array $tally,
        public LengthAwarePaginator $voters,
        public bool $canVote,
        public bool $canEdit,
        public bool $canCancel,
        public bool $isCreator,
        public string $rules,
        public array $body,
    ) {}

    /** @return array<string, mixed> */
    public function toViewData(): array
    {
        return [
            'motion' => $this->motion,
            'myVote' => $this->myVote,
            'tally' => $this->tally,
            'voters' => $this->voters,
            'canVote' => $this->canVote,
            'canEdit' => $this->canEdit,
            'canCancel' => $this->canCancel,
            'isCreator' => $this->isCreator,
            'rules' => $this->rules,
            'body' => $this->body,
        ];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return self::summary($this->motion, $this->myVote?->choice) + [
            'body' => $this->motion->body,
            'choices' => $this->motion->choiceList(),
            'quorum' => (int) $this->motion->quorum,
            'pass_threshold' => $this->motion->isDecision() ? $this->motion->pass_threshold : null,
            'anonymous' => (bool) $this->motion->anonymous,
            'allow_change' => (bool) $this->motion->allow_change,
            'weighted' => (bool) $this->motion->weighted,
            'show_results' => $this->motion->show_results,
            'rules' => $this->rules,
            'my_vote' => $this->myVote === null ? null : ['choice' => $this->myVote->choice, 'comment' => $this->myVote->comment],
            'results' => $this->tally,
            'voters' => collect($this->voters->items())->map(fn (Vote $v) => ['member_id' => $v->user_id, 'choice' => $v->choice, 'comment' => $v->comment])->values()->all(),
            'permissions' => [
                'can_vote' => $this->canVote,
                'can_edit' => $this->canEdit,
                'can_cancel' => $this->canCancel,
            ],
        ];
    }

    /** Compact representation shared by lists and the detail view. @return array<string, mixed> */
    public static function summary(Motion $motion, ?string $myChoice = null): array
    {
        return [
            'id' => (int) $motion->id,
            'title' => $motion->title,
            'summary' => $motion->summary,
            'kind' => $motion->kind,
            'status' => $motion->status,
            'outcome' => $motion->outcome,
            'min_tier_rank' => (int) $motion->min_tier_rank,
            'opens_at' => $motion->opens_at?->toIso8601String(),
            'closes_at' => $motion->closes_at?->toIso8601String(),
            'closed_at' => $motion->closed_at?->toIso8601String(),
            'votes_count' => (int) ($motion->votes_count ?? $motion->votes()->count()),
            'my_choice' => $myChoice,
        ];
    }
}
