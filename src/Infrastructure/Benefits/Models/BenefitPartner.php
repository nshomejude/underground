<?php

declare(strict_types=1);

namespace Infrastructure\Benefits\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property ?int $user_id
 * @property bool $is_active
 */
final class BenefitPartner extends Model
{
    protected $table = 'benefit_partners';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'user_id' => 'integer'];
    }

    /** @return HasMany<Benefit, $this> */
    public function benefits(): HasMany
    {
        return $this->hasMany(Benefit::class, 'partner_id');
    }
}
