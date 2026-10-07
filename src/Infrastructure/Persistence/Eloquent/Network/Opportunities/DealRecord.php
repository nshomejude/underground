<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Network\Opportunities;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $owner_id
 * @property int $counterparty_id
 * @property int|null $connection_id
 * @property int|null $opportunity_id
 * @property string $title
 * @property string $stage
 * @property int|null $value_minor
 * @property string $currency
 * @property string|null $lost_reason
 */
final class DealRecord extends Model
{
    protected $table = 'deals';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value_minor' => 'integer', 'closed_at' => 'datetime'];
    }

    /** @param  Builder<self>  $query */
    public function scopeInvolving(Builder $query, int $userId): void
    {
        $query->where(fn (Builder $w) => $w->where('owner_id', $userId)->orWhere('counterparty_id', $userId));
    }

    public function involves(int $userId): bool
    {
        return $this->owner_id === $userId || $this->counterparty_id === $userId;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counterparty_id');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(DealStageChangeRecord::class, 'deal_id')->orderBy('id');
    }
}
