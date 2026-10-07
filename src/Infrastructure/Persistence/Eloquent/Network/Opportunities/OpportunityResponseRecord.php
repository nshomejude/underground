<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Network\Opportunities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $opportunity_id
 * @property int $responder_id
 * @property string $message
 * @property string $status pending|accepted|declined
 * @property int|null $match_score
 */
final class OpportunityResponseRecord extends Model
{
    protected $table = 'opportunity_responses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'match_score' => 'integer'];
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(OpportunityRecord::class, 'opportunity_id');
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responder_id');
    }
}
