<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Models;

use Illuminate\Database\Eloquent\Model;

final class ProjectMilestone extends Model
{
    protected $table = 'project_milestones';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['due_date' => 'immutable_date', 'completed_at' => 'immutable_datetime', 'position' => 'integer'];
    }
}
