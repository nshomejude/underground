<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Network\Opportunities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $member_id
 * @property string $type
 * @property string $title
 * @property string $description
 * @property list<string> $sectors
 * @property list<string>|null $wanted_roles
 * @property string|null $region
 * @property int|null $value_min_minor
 * @property int|null $value_max_minor
 * @property string $currency
 * @property Carbon|null $deadline
 * @property string $visibility
 * @property string $status
 */
final class OpportunityRecord extends Model
{
    protected $table = 'opportunities';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'sectors' => 'array',
            'wanted_roles' => 'array',
            'value_min_minor' => 'integer',
            'value_max_minor' => 'integer',
            'deadline' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(OpportunityResponseRecord::class, 'opportunity_id');
    }
}
