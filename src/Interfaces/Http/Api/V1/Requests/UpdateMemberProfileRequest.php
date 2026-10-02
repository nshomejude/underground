<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Requests;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Foundation\Http\FormRequest;
use Domain\Network\Profile\MemberProfile;

/** PATCH /profile: any subset of the editable profile fields. */
final class UpdateMemberProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [];

        foreach (ProfileUpdateRequest::fieldRules() as $key => $rule) {
            $root = explode('.', $key)[0];
            if (in_array($root, MemberProfile::EDITABLE, true)) {
                $rules[$key] = $root === $key ? ['sometimes', ...$rule] : $rule;
            }
        }

        return $rules;
    }

    /** @return array<string, mixed> */
    public function changes(): array
    {
        return $this->validated();
    }
}
