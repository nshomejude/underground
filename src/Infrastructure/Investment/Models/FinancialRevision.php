<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Models;

use Illuminate\Database\Eloquent\Model;

/** An archived earlier version of a financial report, kept when a submitted report is corrected. */
class FinancialRevision extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'company_financial_revisions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'revision' => 'integer'];
    }
}
