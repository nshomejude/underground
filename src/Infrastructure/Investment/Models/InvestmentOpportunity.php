<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Models;

use Domain\Investment\ValueObjects\OpportunityStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Infrastructure\Companies\Models\Company;

/**
 * @property int $id
 * @property int $company_id
 * @property string $title
 * @property string $status
 * @property string $currency
 * @property int $amount_sought_minor
 * @property bool $is_hidden
 * @property bool $share_financials
 */
class InvestmentOpportunity extends Model
{
    protected $table = 'investment_opportunities';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_sought_minor' => 'integer',
            'min_ticket_minor' => 'integer',
            'use_of_funds' => 'array',
            'traction' => 'array',
            'team' => 'array',
            'share_financials' => 'boolean',
            'is_hidden' => 'boolean',
            'deadline' => 'date',
            'published_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(InvestmentDocument::class, 'opportunity_id')->orderBy('id');
    }

    public function interests(): HasMany
    {
        return $this->hasMany(InvestmentInterest::class, 'opportunity_id')->orderByDesc('id');
    }

    public function statusEnum(): OpportunityStatus
    {
        return OpportunityStatus::from($this->status);
    }
}
