<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ProjectKpi extends Model
{
    protected $table = 'project_kpis';

    protected $guarded = [];

    /** @return HasMany<ProjectKpiReading, $this> */
    public function readings(): HasMany
    {
        return $this->hasMany(ProjectKpiReading::class)->orderBy('as_of')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['baseline' => 'float', 'target' => 'float', 'current' => 'float', 'as_of' => 'immutable_date', 'project_id' => 'integer'];
    }
}
