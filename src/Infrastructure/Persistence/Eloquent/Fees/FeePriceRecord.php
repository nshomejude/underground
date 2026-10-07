<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Fees;

use Illuminate\Database\Eloquent\Model;

final class FeePriceRecord extends Model
{
    protected $table = 'fee_prices';

    protected $guarded = [];

    protected $casts = ['amount_minor' => 'integer'];
}
