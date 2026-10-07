<?php

declare(strict_types=1);

namespace Application\Investment\Support;

use Domain\Investment\ValueObjects\Instrument;
use Illuminate\Validation\Rule;

/** Validation rules and column mapping for a funding round (shared by the API and the web form). */
final class OpportunityInput
{
    public const STAGES = ['idea' => 'Idea', 'seed' => 'Seed', 'early' => 'Early growth', 'growth' => 'Growth', 'mature' => 'Mature'];

    public const REVENUE_BANDS = ['pre_revenue' => 'Pre-revenue', 'lt_10m' => '< 10M XAF', '10m_50m' => '10M to 50M XAF', '50m_250m' => '50M to 250M XAF', '250m_1b' => '250M to 1B XAF', 'gt_1b' => '> 1B XAF'];

    public const COLUMNS = ['title', 'summary', 'amount_sought_minor', 'min_ticket_minor', 'currency', 'instrument', 'stage', 'use_of_funds', 'traction', 'assets', 'team', 'share_financials', 'deadline'];

    /** @return array<string, list<mixed>> */
    public static function rules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';
        $money = ['integer', 'min:0', 'max:9000000000000000'];

        return [
            'title' => [$req, 'string', 'max:160'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'amount_sought_minor' => [$req, ...$money, 'min:1'],
            'min_ticket_minor' => ['sometimes', 'nullable', ...$money],
            'currency' => ['sometimes', 'string', 'size:3', 'alpha', 'uppercase'],
            'instrument' => [$req, Rule::in(Instrument::values())],
            'stage' => ['sometimes', 'nullable', Rule::in(array_keys(self::STAGES))],
            'deadline' => ['sometimes', 'nullable', 'date', 'after:today'],
            'assets' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'share_financials' => ['sometimes', 'boolean'],

            'use_of_funds' => ['sometimes', 'nullable', 'array', 'max:20'],
            'use_of_funds.*.label' => ['required', 'string', 'max:120'],
            'use_of_funds.*.amount_minor' => ['required', ...$money],

            'team' => ['sometimes', 'nullable', 'array', 'max:30'],
            'team.*.name' => ['required', 'string', 'max:120'],
            'team.*.role' => ['required', 'string', 'max:120'],

            'traction' => ['sometimes', 'nullable', 'array'],
            'traction.revenue_band' => ['sometimes', 'nullable', Rule::in(array_keys(self::REVENUE_BANDS))],
            'traction.employees' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'traction.customers' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'traction.milestones' => ['sometimes', 'array', 'max:30'],
            'traction.milestones.*.title' => ['required', 'string', 'max:200'],
            'traction.milestones.*.date' => ['required', 'date'],
            'traction.certifications' => ['sometimes', 'array', 'max:30'],
            'traction.certifications.*' => ['string', 'max:200'],
            'traction.awards' => ['sometimes', 'array', 'max:30'],
            'traction.awards.*' => ['string', 'max:200'],
            'traction.past_funding' => ['sometimes', 'array', 'max:30'],
            'traction.past_funding.*.source' => ['required', 'string', 'max:200'],
            'traction.past_funding.*.amount_minor' => ['required', ...$money],
            'traction.past_funding.*.date' => ['required', 'date'],
        ];
    }

    /**
     * Keeps only known keys (and only known traction keys).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function columns(array $input): array
    {
        $out = array_intersect_key($input, array_flip(self::COLUMNS));

        if (isset($out['traction']) && is_array($out['traction'])) {
            $out['traction'] = array_intersect_key($out['traction'], array_flip(['revenue_band', 'employees', 'customers', 'milestones', 'certifications', 'awards', 'past_funding']));
        }

        if (array_key_exists('currency', $out) && $out['currency'] === null) {
            unset($out['currency']);
        }

        return $out;
    }
}
