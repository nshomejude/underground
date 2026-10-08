<?php

declare(strict_types=1);

namespace Application\Governance\Support;

use App\Models\Motion;
use Illuminate\Database\Eloquent\Builder;

/** The three lists a member sees: open for their vote, decided, and their own drafts/scheduled. */
final class MemberMotionBuckets
{
    /** Motions the member's rank may see; staff administrators count as the top rank. */
    public static function eligible(int $rank): Builder
    {
        // votes_count is a column maintained by App\Models\Vote (no correlated count per motion).
        return Motion::query()->where('min_tier_rank', '<=', $rank);
    }

    public static function open(int $rank): Builder
    {
        return self::eligible($rank)->where('status', Motion::OPEN)->where('opens_at', '<=', now())->where('closes_at', '>', now());
    }

    public static function decided(int $rank): Builder
    {
        return self::eligible($rank)->where(function ($q): void {
            $q->whereIn('status', [Motion::PASSED, Motion::REJECTED, Motion::CLOSED])
                ->orWhere(fn ($c) => $c->where('status', Motion::CANCELLED)->whereNotNull('published_at'));
        });
    }

    public static function mine(int $userId): Builder
    {
        return Motion::query()->where('created_by', $userId)
            ->where(function ($q): void {
                $q->where('status', Motion::DRAFT)->orWhere(fn ($c) => $c->where('status', Motion::OPEN)->where('opens_at', '>', now()));
            });
    }
}
