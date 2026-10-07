<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Models;

use Illuminate\Database\Eloquent\Model;

final class ProjectContribution extends Model
{
    protected $table = 'project_contributions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'is_anonymous' => 'boolean', 'confirmed_at' => 'immutable_datetime', 'member_id' => 'integer', 'project_id' => 'integer'];
    }
}
