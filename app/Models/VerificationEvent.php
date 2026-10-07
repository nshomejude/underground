<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Audit trail of everything that happens to a verification submission. */
final class VerificationEvent extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'kind',
        'verification_id',
        'actor_id',
        'event',
        'note',
        'meta',
    ];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
