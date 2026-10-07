<?php

declare(strict_types=1);

namespace Interfaces\Http\Web\Petitions\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shared by the web form and POST /api/v1/petitions. */
final class StorePetitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:10', 'max:160'],
            'summary' => ['required', 'string', 'min:20', 'max:500'],
            'demands' => ['required', 'string', 'min:20', 'max:10000'],
            'target_authority' => ['required', 'string', 'min:3', 'max:160'],
            'category' => ['nullable', 'string', Rule::in(array_keys((array) config('network.sectors', [])))],
            'signature_goal' => ['required', 'integer', 'min:1', 'max:1000000'],
            'closes_at' => ['required', 'date'],
        ];
    }
}
