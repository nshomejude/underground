<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Dues;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $number
 * @property int $user_id
 * @property string $status
 */
final class DuesInvoiceRecord extends Model
{
    protected $table = 'dues_invoices';

    protected $guarded = [];

    protected $casts = [
        'year' => 'integer',
        'amount_minor' => 'integer',
        'company_id' => 'integer',
        'due_date' => 'immutable_date',
        'grace_until' => 'immutable_date',
        'issued_at' => 'immutable_datetime',
        'paid_at' => 'immutable_datetime',
        'last_reminded_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Open and past its due date (today, in the app timezone). */
    public function isOverdue(): bool
    {
        return $this->status === 'issued' && $this->due_date->format('Y-m-d') < now()->format('Y-m-d');
    }

    public function displayStatus(): string
    {
        if ($this->status !== 'issued') {
            return $this->status;
        }

        return $this->isOverdue() ? 'overdue' : 'issued';
    }
}
