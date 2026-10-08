<?php

declare(strict_types=1);

namespace Infrastructure\Governance;

use App\Models\Motion;
use App\Models\MotionEvent;
use App\Models\Vote;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\ValueObjects\MotionSnapshot;
use Domain\Governance\ValueObjects\MotionStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

final class EloquentMotionRepository implements MotionRepository
{
    private const TALLY_TTL_SECONDS = 10;

    public function snapshot(int $motionId, bool $forUpdate = false): ?MotionSnapshot
    {
        $motion = Motion::query()->when($forUpdate, fn ($q) => $q->lockForUpdate())->find($motionId);

        return $motion === null ? null : $this->toSnapshot($motion);
    }

    public function insert(array $attributes): int
    {
        return (int) Motion::query()->create($attributes + ['status' => MotionStatus::DRAFT])->id;
    }

    public function update(int $motionId, array $attributes): void
    {
        Motion::query()->findOrFail($motionId)->update($attributes);
    }

    public function log(int $motionId, string $event, ?int $userId = null, ?array $data = null): void
    {
        MotionEvent::query()->create([
            'motion_id' => $motionId,
            'user_id' => $userId,
            'event' => $event,
            'data' => $data === [] ? null : $data,
        ]);
    }

    public function ballots(int $motionId): array
    {
        // Cached briefly during open votes; every vote write forgets it (App\Models\Vote, updateVote).
        return Cache::remember(Vote::tallyCacheKey($motionId), self::TALLY_TTL_SECONDS, fn (): array => Vote::query()->toBase()->where('motion_id', $motionId)
            ->selectRaw('choice, SUM(weight) as weight, COUNT(*) as voters')
            ->groupBy('choice')->orderBy('choice')->get()
            ->map(fn (object $row) => ['choice' => (string) $row->choice, 'weight' => (int) $row->weight, 'voters' => (int) $row->voters])
            ->all());
    }

    public function findVote(int $motionId, int $userId, bool $forUpdate = false): ?array
    {
        $vote = Vote::query()->where('motion_id', $motionId)->where('user_id', $userId)
            ->when($forUpdate, fn ($q) => $q->lockForUpdate())->first();

        return $vote === null ? null : ['id' => (int) $vote->id, 'choice' => (string) $vote->choice];
    }

    public function insertVote(int $motionId, int $userId, string $choice, int $weight, ?string $comment): ?int
    {
        try {
            return (int) Vote::query()->create([
                'motion_id' => $motionId,
                'user_id' => $userId,
                'choice' => $choice,
                'weight' => $weight,
                'comment' => $comment,
            ])->id;
        } catch (QueryException) {
            return null;
        }
    }

    public function updateVote(int $voteId, string $choice, int $weight, ?string $comment): void
    {
        Vote::query()->whereKey($voteId)->update(['choice' => $choice, 'weight' => $weight, 'comment' => $comment]);
        if (($motionId = Vote::query()->whereKey($voteId)->value('motion_id')) !== null) {
            Cache::forget(Vote::tallyCacheKey((int) $motionId));
        }
    }

    public function countVotes(int $motionId): int
    {
        return Vote::query()->where('motion_id', $motionId)->count();
    }

    public function dueToClose(): array
    {
        return Motion::query()->where('status', MotionStatus::OPEN)->where('closes_at', '<=', now())
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function dueToAnnounceOpening(): array
    {
        return Motion::query()->where('status', MotionStatus::OPEN)->whereNull('notified_at')
            ->where('opens_at', '<=', now())->where('closes_at', '>', now())
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function dueForReminder(): array
    {
        return Motion::query()->where('status', MotionStatus::OPEN)->whereNull('reminder_sent_at')
            ->where('opens_at', '<=', now())->where('closes_at', '<=', now()->addDay())->where('closes_at', '>', now())
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function decidedNotAnnounced(): array
    {
        return Motion::query()->whereIn('status', MotionStatus::DECIDED)->whereNull('closed_notified_at')
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function toSnapshot(Motion $m): MotionSnapshot
    {
        return new MotionSnapshot(
            id: (int) $m->id,
            createdBy: (int) $m->created_by,
            title: (string) $m->title,
            status: (string) $m->status,
            kind: (string) $m->kind,
            minTierRank: (int) $m->min_tier_rank,
            choices: $m->choiceList(),
            quorum: (int) $m->quorum,
            passThreshold: (float) $m->pass_threshold,
            anonymous: (bool) $m->anonymous,
            allowChange: (bool) $m->allow_change,
            weighted: (bool) $m->weighted,
            showResults: (string) $m->show_results,
            opensAt: $m->opens_at,
            closesAt: $m->closes_at,
            publishedAt: $m->published_at,
            hasVotes: $m->votes()->exists(),
            outcome: $m->outcome,
            closedAt: $m->closed_at,
            closedEarly: (bool) ($m->result['closed_early'] ?? false),
        );
    }
}
