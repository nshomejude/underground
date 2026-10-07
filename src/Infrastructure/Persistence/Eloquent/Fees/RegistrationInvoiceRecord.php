<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Fees;

use Illuminate\Database\Eloquent\Model;

final class RegistrationInvoiceRecord extends Model
{
    protected $table = 'registration_invoices';

    protected $guarded = [];

    protected $casts = ['amount_minor' => 'integer', 'user_id' => 'integer', 'issued_at' => 'immutable_datetime', 'paid_at' => 'immutable_datetime'];
}
