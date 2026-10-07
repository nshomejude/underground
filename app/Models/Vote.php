<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\VoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/**
 * One row per member per motion (unique), which prevents double voting.
 * For anonymous motions the row still exists but no view, export or audit
 * entry ever shows which member chose what.
 */
final class Vote extends Model
{
    /** @use HasFactory<VoteFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'motion_id',
        'user_id',
        'choice',
        'weight',
        'comment',
    ];

    /** Cache key of a motion's tally (EloquentMotionRepository::ballots). */
    public static function tallyCacheKey(int $motionId): string
    {
        return 'motion:'.$motionId.':tally';
    }

    protected static function booted(): void
    {
        // Keep motions.votes_count and the cached tally current for every write that goes
        // through the model (the repository, factories, seeders).
        self::created(function (self $vote): void {
            Motion::query()->whereKey($vote->motion_id)->increment('votes_count');
            Cache::forget(self::tallyCacheKey((int) $vote->motion_id));
        });
        self::updated(fn (self $vote) => Cache::forget(self::tallyCacheKey((int) $vote->motion_id)));
        self::deleted(function (self $vote): void {
            Motion::query()->whereKey($vote->motion_id)->where('votes_count', '>', 0)->decrement('votes_count');
            Cache::forget(self::tallyCacheKey((int) $vote->motion_id));
        });
    }

    public function motion(): BelongsTo
    {
        return $this->belongsTo(Motion::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
