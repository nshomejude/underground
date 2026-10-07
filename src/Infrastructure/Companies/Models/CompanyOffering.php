<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyOffering extends Model
{
    protected $table = 'company_offerings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price_from_minor' => 'integer', 'is_export' => 'boolean', 'is_published' => 'boolean', 'position' => 'integer'];
    }
}
