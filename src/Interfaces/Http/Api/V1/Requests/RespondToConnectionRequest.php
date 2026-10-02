<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** POST /connections/{id}/respond */
final class RespondToConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['action' => ['required', 'in:accept,decline']];
    }
}
