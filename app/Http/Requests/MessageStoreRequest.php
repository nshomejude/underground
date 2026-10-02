<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Domain\Messaging\Policies\MessagingPolicy;
use Illuminate\Foundation\Http\FormRequest;

final class MessageStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim(str_replace("\r\n", "\n", $this->input('body')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'min:1', 'max:'.MessagingPolicy::MAX_LENGTH]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'body.required' => 'Write a message before sending.',
            'body.max' => 'Messages can be up to '.MessagingPolicy::MAX_LENGTH.' characters.',
        ];
    }
}
