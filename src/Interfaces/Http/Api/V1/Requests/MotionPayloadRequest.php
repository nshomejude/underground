<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Requests;

use App\Http\Requests\MotionRequest;

/**
 * Create/edit a motion over the API: the same fields and rules as the member form, with a boolean
 * `publish` instead of the form's `intent`.
 */
final class MotionPayloadRequest extends MotionRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['intent' => $this->boolean('publish') ? 'publish' : 'draft']);

        parent::prepareForValidation();
    }
}
