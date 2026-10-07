<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A private data-room document (pitch deck, business plan, statements). Never a public URL.
 *
 * @property int $id
 * @property int $opportunity_id
 * @property string $kind
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 */
class InvestmentDocument extends Model
{
    public const KINDS = ['pitch_deck' => 'Pitch deck', 'business_plan' => 'Business plan', 'financial_statements' => 'Financial statements', 'other' => 'Other'];

    protected $table = 'investment_documents';

    protected $guarded = ['id'];

    protected $hidden = ['path'];

    protected $casts = ['staff_visible' => 'boolean'];
}
