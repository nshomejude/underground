<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyBranch extends Model
{
    protected $table = 'company_branches';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_headquarters' => 'boolean'];
    }
}
