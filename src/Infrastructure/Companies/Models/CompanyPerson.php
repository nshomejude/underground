<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Models;

use Illuminate\Database\Eloquent\Model;

/** A key person. email and phone are private to the company and staff admins. */
class CompanyPerson extends Model
{
    protected $table = 'company_people';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_public' => 'boolean', 'position' => 'integer'];
    }
}
