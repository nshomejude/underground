<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Network\Opportunities;

use Illuminate\Database\Eloquent\Model;

final class DealStageChangeRecord extends Model
{
    public $timestamps = false;

    protected $table = 'deal_stage_changes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value_minor' => 'integer', 'changed_at' => 'datetime'];
    }
}
