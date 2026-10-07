<?php

declare(strict_types=1);

namespace Infrastructure\Governance\Proposals\Models;

use App\Models\Motion;
use App\Models\User;
use Domain\Governance\Proposals\Proposal;
use Domain\Governance\Proposals\ProposalStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $author_id
 * @property string $status
 * @property int $supporters_count
 * @property ?int $motion_id
 */
final class ProposalRecord extends Model
{
    protected $table = 'proposals';

    protected $guarded = ['id'];

    protected $casts = [
        'attachments' => 'array',
        'supporters_count' => 'integer',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'promoted_at' => 'datetime',
    ];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function motion(): BelongsTo
    {
        return $this->belongsTo(Motion::class, 'motion_id');
    }

    public function supports(): HasMany
    {
        return $this->hasMany(ProposalSupportRecord::class, 'proposal_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ProposalCommentRecord::class, 'proposal_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(ProposalEventRecord::class, 'proposal_id');
    }

    public function statusEnum(): ProposalStatus
    {
        return ProposalStatus::from($this->status);
    }

    public function toDomain(): Proposal
    {
        return new Proposal((int) $this->id, (int) $this->author_id, $this->statusEnum(), (int) $this->supporters_count, $this->motion_id === null ? null : (int) $this->motion_id);
    }
}
