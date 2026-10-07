<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\RevenueSharing;

use Illuminate\Validation\Rule;

/** Validation rules for recording a settlement (API and admin form). */
final class SettlementInput
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'beneficiary' => ['required', 'string', 'max:40'],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'settled_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['required', 'string', 'max:120'],
            'method' => ['required', Rule::in(array_keys((array) config('revenue_share.settlement_methods')))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'proof' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }
}
