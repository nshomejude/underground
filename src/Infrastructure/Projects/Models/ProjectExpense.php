<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Models;

use Illuminate\Database\Eloquent\Model;

final class ProjectExpense extends Model
{
    protected $table = 'project_expenses';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'spent_on' => 'immutable_date', 'recorded_at' => 'immutable_datetime', 'project_id' => 'integer', 'recorded_by' => 'integer', 'approved_by' => 'integer'];
    }
}
