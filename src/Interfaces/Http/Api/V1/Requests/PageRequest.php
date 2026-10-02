<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Query string for the list endpoints: cursor pagination plus the directory and connection filters. */
final class PageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'cursor' => ['nullable', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'view' => ['nullable', Rule::in(['accepted', 'received', 'sent', 'blocked'])],
            'q' => ['nullable', 'string', 'max:100'],
            'sector' => ['nullable', 'array', 'max:14'],
            'sector.*' => ['string', Rule::in(array_keys((array) config('network.sectors')))],
            'role' => ['nullable', 'string', Rule::in(array_keys((array) config('network.supply_chain_roles')))],
            'tier' => ['nullable', 'string', Rule::in(array_keys((array) config('network.tier_ranks')))],
            'country' => ['nullable', 'string', 'max:80'],
            'open' => ['nullable', 'boolean'],
            'company' => ['nullable', 'boolean'],
        ];
    }

    public function cursorValue(): ?string
    {
        return $this->validated('cursor');
    }

    public function limitValue(int $default = 25): int
    {
        return (int) ($this->validated('limit') ?? $default);
    }

    /** @return array<string, mixed> */
    public function directoryFilters(): array
    {
        $v = $this->validated();

        return [
            'q' => trim((string) ($v['q'] ?? '')),
            'sector' => array_values($v['sector'] ?? []),
            'role' => (string) ($v['role'] ?? ''),
            'tier' => (string) ($v['tier'] ?? ''),
            'country' => (string) ($v['country'] ?? ''),
            'open' => (bool) ($v['open'] ?? false),
            'company' => (bool) ($v['company'] ?? false),
        ];
    }
}
