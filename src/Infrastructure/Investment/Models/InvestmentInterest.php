<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An investor's interest in a round, optionally with a data-room access request.
 *
 * @property int $id
 * @property int $opportunity_id
 * @property int $investor_id
 * @property bool $wants_documents
 * @property string $access none|requested|granted|declined
 */
class InvestmentInterest extends Model
{
    protected $table = 'investment_interests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['wants_documents' => 'boolean', 'ticket_minor' => 'integer', 'decided_at' => 'datetime'];
    }

    public function investor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'investor_id');
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(InvestmentOpportunity::class, 'opportunity_id');
    }
}
