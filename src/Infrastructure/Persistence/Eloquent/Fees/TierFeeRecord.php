<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Fees;

use Illuminate\Database\Eloquent\Model;

final class TierFeeRecord extends Model
{
    protected $table = 'tier_fees';

    protected $guarded = [];

    protected $casts = ['registration_fee_minor' => 'integer'];
}
