<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Fees;

use Illuminate\Database\Eloquent\Model;

final class PrintRequestRecord extends Model
{
    protected $table = 'print_requests';

    protected $guarded = [];

    protected $casts = ['amount_minor' => 'integer', 'user_id' => 'integer', 'paid_at' => 'immutable_datetime'];
}
