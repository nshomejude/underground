<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Models;

use Illuminate\Database\Eloquent\Model;

final class ProjectHistory extends Model
{
    protected $table = 'project_history';

    protected $guarded = [];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
