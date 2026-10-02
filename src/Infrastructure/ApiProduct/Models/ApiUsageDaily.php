<?php

declare(strict_types=1);

namespace Infrastructure\ApiProduct\Models;

use Illuminate\Database\Eloquent\Model;

final class ApiUsageDaily extends Model
{
    protected $table = 'api_usage_daily';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
