<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Plans;

use App\Models\MembershipPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $plan_id
 * @property string $status
 */
final class PlanSubscriptionRecord extends Model
{
    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    protected $table = 'plan_subscriptions';

    protected $guarded = [];

    protected $casts = [
        'amount_minor' => 'integer',
        'period_start' => 'immutable_date',
        'period_end' => 'immutable_date',
        'activated_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<MembershipPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'plan_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
