<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Opportunities;

use Application\Network\Opportunities\Commands\RateMatch;
use Domain\Network\Opportunities\DealStage;
use Domain\Network\Opportunities\OpportunityType;
use Illuminate\Validation\Rule;

/** Validation rules shared by the API and the member web pages. */
final class OpportunityInput
{
    /** @return array<string, mixed> */
    public static function opportunity(bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return [
            'type' => [$partial ? 'prohibited' : 'required', Rule::in(OpportunityType::values())],
            'title' => [$req, 'string', 'min:5', 'max:160'],
            'description' => [$req, 'string', 'min:20', 'max:5000'],
            'sectors' => [$req, 'array', 'min:1', 'max:5'],
            'sectors.*' => ['string', 'distinct', Rule::in(array_keys((array) config('network.sectors')))],
            'wanted_roles' => ['sometimes', 'nullable', 'array', 'max:5'],
            'wanted_roles.*' => ['string', 'distinct', Rule::in(array_keys((array) config('network.supply_chain_roles')))],
            'region' => ['sometimes', 'nullable', 'string', 'max:80'],
            'value_min_minor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:9000000000000000'],
            'value_max_minor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:9000000000000000'],
            'currency' => ['sometimes', 'string', Rule::in((array) config('matchmaking.currencies'))],
            'deadline' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'visibility' => ['sometimes', Rule::in(['members', 'connections'])],
        ];
    }

    /** @return array<string, mixed> */
    public static function respond(): array
    {
        return ['message' => ['required', 'string', 'min:10', 'max:2000']];
    }

    /** @return array<string, mixed> */
    public static function deal(): array
    {
        return [
            'member' => ['required', 'string', 'max:120'],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'value_minor' => ['nullable', 'integer', 'min:0', 'max:9000000000000000'],
            'currency' => ['sometimes', 'string', Rule::in((array) config('matchmaking.currencies'))],
            'opportunity_id' => ['nullable', 'integer', 'min:1'],
            'stage' => ['sometimes', Rule::in([DealStage::Lead->value, DealStage::Contacted->value, DealStage::Negotiating->value])],
        ];
    }

    /** @return array<string, mixed> */
    public static function stage(): array
    {
        return [
            'stage' => ['required', Rule::in(DealStage::values())],
            'value_minor' => ['nullable', 'integer', 'min:0', 'max:9000000000000000'],
            'lost_reason' => ['nullable', 'string', 'max:300'],
        ];
    }

    /** @return array<string, mixed> */
    public static function feedback(): array
    {
        return [
            'subject_type' => ['required', Rule::in(['member', 'opportunity'])],
            'subject' => ['required', 'string', 'max:120'],
            'useful' => ['required', 'boolean'],
            'reasons' => ['sometimes', 'array', 'max:8'],
            'reasons.*' => ['string', Rule::in(RateMatch::REASONS)],
        ];
    }
}
