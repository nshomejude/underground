<?php

declare(strict_types=1);

namespace Infrastructure\Governance\Proposals\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The audit history of a proposal: who did what, and why. */
final class ProposalEventRecord extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'proposal_events';

    protected $guarded = ['id'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
