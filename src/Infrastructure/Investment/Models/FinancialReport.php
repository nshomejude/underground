<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Models;

use Domain\Investment\ValueObjects\ReportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Infrastructure\Companies\Models\Company;

/**
 * One company's annual figures for one fiscal year (unique per company and year).
 *
 * @property int $id
 * @property int $company_id
 * @property int $fiscal_year
 * @property string $status
 * @property int $revision
 * @property string $currency
 * @property ?int $revenue_minor
 * @property ?int $net_profit_minor
 * @property ?string $attachment_path
 */
class FinancialReport extends Model
{
    /** Figure columns (minor units, except employees). */
    public const FIGURES = ['revenue_minor', 'cost_of_sales_minor', 'operating_expenses_minor', 'net_profit_minor', 'employees', 'exports_minor', 'investment_minor'];

    protected $table = 'company_financial_reports';

    protected $guarded = ['id'];

    protected $hidden = ['attachment_path'];

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer', 'revision' => 'integer', 'employees' => 'integer',
            'revenue_minor' => 'integer', 'cost_of_sales_minor' => 'integer', 'operating_expenses_minor' => 'integer',
            'net_profit_minor' => 'integer', 'exports_minor' => 'integer', 'investment_minor' => 'integer',
            'submitted_at' => 'datetime', 'reviewed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(FinancialRevision::class, 'report_id')->orderByDesc('revision');
    }

    public function statusEnum(): ReportStatus
    {
        return ReportStatus::from($this->status);
    }
}
