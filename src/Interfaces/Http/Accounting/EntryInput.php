<?php

declare(strict_types=1);

namespace Interfaces\Http\Accounting;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Validation shared by the API and the admin page for a manual journal entry. */
final class EntryInput
{
    /** @return array<string, mixed> */
    public static function validate(Request $request): array
    {
        $v = $request->validate([
            'journal' => ['required', Rule::in(array_keys((array) config('accounting.journals')))],
            'date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:120'],
            'currency' => ['nullable', 'string', 'size:3'],
            'lines' => ['required', 'array', 'min:2', 'max:200'],
            'lines.*.account_code' => ['nullable', 'regex:/^\d{1,20}$/'],
            'lines.*.debit_minor' => ['nullable', 'integer', 'min:0'],
            'lines.*.credit_minor' => ['nullable', 'integer', 'min:0'],
            'lines.*.project_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.member_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.memo' => ['nullable', 'string', 'max:255'],
        ]);

        // The admin form posts blank rows; drop them.
        $v['lines'] = array_values(array_filter($v['lines'], static fn (array $l): bool => ($l['account_code'] ?? '') !== ''
            && ((int) ($l['debit_minor'] ?? 0) > 0 || (int) ($l['credit_minor'] ?? 0) > 0)));

        return $v;
    }
}
