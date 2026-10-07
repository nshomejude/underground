<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Models;

use Illuminate\Database\Eloquent\Model;

final class ProjectKpiReading extends Model
{
    protected $table = 'project_kpi_readings';

    protected $guarded = [];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['value' => 'float', 'as_of' => 'immutable_date'];
    }
}
