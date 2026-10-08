<?php

declare(strict_types=1);

namespace Application\Companies\Support;

use Domain\Companies\ValueObjects\TaxId;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Validation\Rule;

/**
 * The editable company profile fields: one set of input rules shared by the web forms and the API,
 * plus the normalisation the handlers apply (so a command built elsewhere is checked too).
 */
final class CompanyProfile
{
    public const FIELDS = [
        'legal_name', 'trade_name', 'registration_number', 'tax_id', 'legal_form', 'size_band',
        'employees_count', 'founded_year', 'region', 'city', 'address', 'website', 'phone', 'email', 'description',
        'public_listing',
    ];

    /** @return array<string, list<mixed>> */
    public static function rules(bool $creating): array
    {
        $optional = ['sometimes', 'nullable'];

        return [
            'legal_name' => [$creating ? 'required' : 'sometimes', 'string', 'min:2', 'max:200'],
            'trade_name' => [...$optional, 'string', 'max:200'],
            'registration_number' => [...$optional, 'string', 'max:64', 'regex:/^[A-Za-z0-9\/ .-]+$/'],
            'tax_id' => [...$optional, 'string', 'max:32'],
            'legal_form' => [...$optional, Rule::in(array_keys((array) config('companies.legal_forms')))],
            'size_band' => [...$optional, Rule::in(array_keys((array) config('companies.size_bands')))],
            'employees_count' => [...$optional, 'integer', 'min:0', 'max:1000000'],
            'founded_year' => [...$optional, 'integer', 'min:1850', 'max:'.(int) date('Y')],
            'region' => [...$optional, Rule::in(array_keys((array) config('companies.regions')))],
            'city' => [...$optional, 'string', 'max:120'],
            'address' => [...$optional, 'string', 'max:500'],
            'website' => [...$optional, 'url:http,https', 'max:255'],
            'phone' => [...$optional, 'string', 'max:40', 'regex:/^[0-9+() .-]+$/'],
            'email' => [...$optional, 'email', 'max:255'],
            'description' => [...$optional, 'string', 'max:5000'],
            'public_listing' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> column => value, only for the fields present
     */
    public static function columns(array $input): array
    {
        $columns = [];

        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $input)) {
                continue;
            }

            $value = $input[$field];

            if ($field === 'public_listing') {
                $columns['public_listing'] = filter_var($value, FILTER_VALIDATE_BOOLEAN);

                continue;
            }

            $value = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;

            if ($field === 'tax_id') {
                $tax = $value === null ? null : TaxId::fromString((string) $value);
                $columns['tax_id'] = $tax?->value;
                $columns['tax_id_last4'] = $tax?->last4();

                continue;
            }

            if ($field === 'legal_name' && $value === null) {
                throw RuleViolation::invalid('The legal name is required.', 'legal_name');
            }

            foreach (['region' => 'regions', 'legal_form' => 'legal_forms', 'size_band' => 'size_bands'] as $key => $config) {
                if ($field === $key && $value !== null && ! array_key_exists((string) $value, (array) config("companies.{$config}"))) {
                    throw RuleViolation::invalid("Choose one of the listed values for {$key}.", $key);
                }
            }

            $columns[$field] = in_array($field, ['employees_count', 'founded_year'], true) && $value !== null ? (int) $value : $value;
        }

        return $columns;
    }
}
