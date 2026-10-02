<?php

declare(strict_types=1);

namespace Infrastructure\ApiProduct\Models;

use Illuminate\Database\Eloquent\Model;

final class ApiUsage extends Model
{
    protected $table = 'api_usage';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'status' => 'integer', 'latency_ms' => 'integer'];
    }
}
