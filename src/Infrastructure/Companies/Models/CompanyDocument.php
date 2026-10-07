<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Models;

use Illuminate\Database\Eloquent\Model;

/** A file in the company's private document vault. `path` is never exposed. */
class CompanyDocument extends Model
{
    protected $table = 'company_documents';

    protected $guarded = ['id'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['issued_at' => 'date', 'expires_at' => 'date', 'reviewed_at' => 'datetime', 'size' => 'integer'];
    }
}
