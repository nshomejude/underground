<?php

declare(strict_types=1);

namespace Interfaces\Http\Proposals;

use Domain\Governance\Proposals\ProposalCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The proposal form, shared by the API and the member pages. Authorisation happens in the handlers. */
final class ProposalPayloadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:5', 'max:160'],
            'problem' => ['required', 'string', 'min:20', 'max:5000'],
            'proposed_change' => ['required', 'string', 'min:20', 'max:5000'],
            'rationale' => ['nullable', 'string', 'max:5000'],
            'category' => ['required', Rule::in(ProposalCategory::values())],
            'sector' => ['nullable', 'string', 'max:80'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*.name' => ['nullable', 'string', 'max:120'],
            'attachments.*.url' => ['required_with:attachments', 'url:https', 'max:500'],
            'submit' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    public function proposalData(): array
    {
        $data = $this->safe()->except('submit');
        $data['attachments'] = array_values(array_filter((array) ($data['attachments'] ?? []), fn ($a) => is_array($a) && ! empty($a['url'])));

        return $data;
    }

    public function wantsToSubmit(): bool
    {
        return $this->boolean('submit');
    }

    protected function prepareForValidation(): void
    {
        // The web form posts attachment rows that may be blank.
        if (is_array($this->input('attachments'))) {
            $this->merge(['attachments' => array_values(array_filter($this->input('attachments'), fn ($a) => is_array($a) && trim((string) ($a['url'] ?? '')) !== ''))]);
        }
    }
}
