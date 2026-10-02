<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Requests;

use App\Http\Requests\PlanChangeFormRequest;
use Illuminate\Foundation\Http\FormRequest;

/** POST /plan-requests */
final class StorePlanChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return (new PlanChangeFormRequest)->rules();
    }
}
