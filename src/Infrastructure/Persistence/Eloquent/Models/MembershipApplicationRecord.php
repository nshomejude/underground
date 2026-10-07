<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MembershipApplicationRecord extends Model
{
    protected $table = 'membership_applications';

    protected $guarded = [];

    protected $casts = ['submitted_at' => 'immutable_datetime'];

    /** Statements are sensitive; keep them out of logs and stack traces. */
    protected $hidden = ['statement'];

    /** Emails are stored lowercased so lookups and joins are plain equality. */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }

    /** @return BelongsTo<MembershipTierRecord, $this> */
    public function tier(): BelongsTo
    {
        return $this->belongsTo(MembershipTierRecord::class, 'tier_id');
    }
}
