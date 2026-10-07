<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Dues;

use Illuminate\Database\Eloquent\Model;

final class DuesScheduleRecord extends Model
{
    protected $table = 'dues_schedules';

    protected $guarded = [];

    protected $casts = [
        'year' => 'integer',
        'amount_minor' => 'integer',
        'grace_days' => 'integer',
        'due_date' => 'immutable_date',
    ];
}
