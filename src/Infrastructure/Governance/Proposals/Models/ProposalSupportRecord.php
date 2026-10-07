<?php

declare(strict_types=1);

namespace Infrastructure\Governance\Proposals\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ProposalSupportRecord extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'proposal_supports';

    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
