<?php

declare(strict_types=1);

namespace Infrastructure\Petitions\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $petition_id
 * @property int $user_id
 * @property string $signer_name
 * @property ?string $signer_role
 * @property Carbon $signed_at
 * @property ?Carbon $revoked_at
 */
final class PetitionSignatureModel extends Model
{
    protected $table = 'petition_signatures';

    /** @var list<string> */
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
            'revoked_at' => 'datetime',
            'user_id' => 'integer',
            'petition_id' => 'integer',
        ];
    }

    public function petition(): BelongsTo
    {
        return $this->belongsTo(PetitionModel::class, 'petition_id');
    }
}
