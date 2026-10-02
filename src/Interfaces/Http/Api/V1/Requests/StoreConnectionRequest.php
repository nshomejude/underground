<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Requests;

use App\Http\Requests\NetworkConnectRequest;
use Illuminate\Foundation\Http\FormRequest;

/** POST /connections: ask a member (by profile slug) to connect or collaborate. */
final class StoreConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['member' => ['required', 'string', 'max:190']] + (new NetworkConnectRequest)->rules();
    }
}
