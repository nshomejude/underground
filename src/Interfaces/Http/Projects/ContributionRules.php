<?php

declare(strict_types=1);

namespace Interfaces\Http\Projects;

use Application\Payments\Commands\InitiatePayment;
use Illuminate\Validation\Rule;

/** Input rules shared by the contribute page and the API. */
final class ContributionRules
{
    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'amount_minor' => ['required', 'integer', 'min:1'],
            'msisdn' => ['required', 'string', 'regex:/^\+?[0-9 ]{8,16}$/'],
            'channel' => ['nullable', Rule::in(InitiatePayment::CHANNELS)],
            'anonymous' => ['nullable', 'boolean'],
            'display_name' => ['nullable', 'string', 'max:80'],
        ];
    }
}
