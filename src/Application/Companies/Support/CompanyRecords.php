<?php

declare(strict_types=1);

namespace Application\Companies\Support;

use Domain\Companies\ValueObjects\OfferingKind;
use Domain\Companies\ValueObjects\PersonRole;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Infrastructure\Companies\Models\CompanyBranch;
use Infrastructure\Companies\Models\CompanyOffering;
use Infrastructure\Companies\Models\CompanyPerson;

/**
 * The company's child records: catalogue offerings, key people and branches.
 * One set of rules per kind, shared by the web forms, the API and the handlers.
 */
final class CompanyRecords
{
    public const OFFERING = 'offering';

    public const PERSON = 'person';

    public const BRANCH = 'branch';

    /** Most records of one kind a company may hold. */
    public const LIMIT = 200;

    /** @return class-string<Model> */
    public static function model(string $kind): string
    {
        return match ($kind) {
            self::OFFERING => CompanyOffering::class,
            self::PERSON => CompanyPerson::class,
            self::BRANCH => CompanyBranch::class,
            default => throw RuleViolation::invalid('Unknown record kind.'),
        };
    }

    /** @return array<string, list<mixed>> */
    public static function rules(string $kind): array
    {
        $opt = ['sometimes', 'nullable'];

        return match ($kind) {
            self::OFFERING => [
                'kind' => ['required', Rule::in(OfferingKind::values())],
                'name' => ['required', 'string', 'max:200'],
                'description' => [...$opt, 'string', 'max:2000'],
                'category' => [...$opt, 'string', 'max:120'],
                'hs_code' => [...$opt, 'string', 'regex:/^\d{4,10}$/'],
                'unit' => [...$opt, 'string', 'max:32'],
                'price_from_minor' => [...$opt, 'integer', 'min:0', 'max:1000000000000'],
                'currency' => [...$opt, 'string', 'size:3', 'alpha'],
                'is_export' => ['sometimes', 'boolean'],
                'is_published' => ['sometimes', 'boolean'],
                'position' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            ],
            self::PERSON => [
                'full_name' => ['required', 'string', 'max:160'],
                'role' => ['required', Rule::in(PersonRole::values())],
                'title' => [...$opt, 'string', 'max:160'],
                'email' => [...$opt, 'email', 'max:255'],
                'phone' => [...$opt, 'string', 'max:40', 'regex:/^[0-9+() .-]+$/'],
                'is_public' => ['sometimes', 'boolean'],
                'position' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            ],
            self::BRANCH => [
                'name' => ['required', 'string', 'max:160'],
                'region' => [...$opt, Rule::in(array_keys((array) config('companies.regions')))],
                'city' => [...$opt, 'string', 'max:120'],
                'address' => [...$opt, 'string', 'max:500'],
                'phone' => [...$opt, 'string', 'max:40', 'regex:/^[0-9+() .-]+$/'],
                'is_headquarters' => ['sometimes', 'boolean'],
            ],
            default => throw RuleViolation::invalid('Unknown record kind.'),
        };
    }

    /**
     * Validates the full record (a save replaces every field) and returns the columns.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function columns(string $kind, array $data): array
    {
        $rules = self::rules($kind);
        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            $field = (string) array_key_first($validator->errors()->messages());

            throw RuleViolation::invalid((string) $validator->errors()->first($field), $field);
        }

        $columns = array_intersect_key($validator->validated(), $rules);

        if ($kind === self::OFFERING && isset($columns['currency'])) {
            $columns['currency'] = strtoupper((string) $columns['currency']);
        }

        return $columns;
    }
}
