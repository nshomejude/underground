<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Models;

use Illuminate\Database\Eloquent\Model;

final class ProjectUpdateAttachment extends Model
{
    protected $table = 'project_update_attachments';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }
}
