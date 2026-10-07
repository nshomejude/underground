<?php

declare(strict_types=1);

namespace Infrastructure\Governance\Proposals\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $proposal_id
 * @property int $user_id
 * @property ?int $parent_id
 */
final class ProposalCommentRecord extends Model
{
    protected $table = 'proposal_comments';

    protected $guarded = ['id'];

    protected $casts = ['hidden_at' => 'datetime', 'reports_count' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }
}
