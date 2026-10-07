<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The admin-approved investor flag: a user with an approved profile is a verified investor.
 *
 * @property int $id
 * @property int $user_id
 * @property string $status pending|approved|rejected
 */
class InvestorProfile extends Model
{
    public const KINDS = ['individual' => 'Individual / angel', 'fund' => 'Investment fund', 'bank' => 'Bank / MFI', 'dfi' => 'Development finance', 'corporate' => 'Corporate', 'other' => 'Other'];

    protected $table = 'investor_profiles';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
