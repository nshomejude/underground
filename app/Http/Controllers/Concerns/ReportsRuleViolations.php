<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Validation\ValidationException;

trait ReportsRuleViolations
{
    /**
     * A rule violation that concerns an input field becomes a validation error on
     * that field (so the form shows it beside the field); any other violation is
     * returned unchanged for the exception handler (its HTTP status applies).
     */
    protected function asValidationError(RuleViolation $violation): ValidationException|RuleViolation
    {
        return $violation->field() === null
            ? $violation
            : ValidationException::withMessages([$violation->field() => $violation->getMessage()]);
    }
}
