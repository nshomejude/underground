<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ProjectUpdate extends Model
{
    protected $table = 'project_updates';

    protected $guarded = [];

    /** @return HasMany<ProjectUpdateAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(ProjectUpdateAttachment::class);
    }

    protected function casts(): array
    {
        return ['published_at' => 'immutable_datetime', 'project_id' => 'integer'];
    }
}
