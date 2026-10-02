<?php

declare(strict_types=1);

namespace Domain\Shared\Exceptions;

use Shared\Exceptions\DomainRuleViolation;

/**
 * A business rule said no. It is a DomainRuleViolation, so /api/* renders it as
 * problem+json with the status and slug given here; for input problems it also
 * names the field, so the Blade UI (and the API) can show it beside the field.
 */
final class RuleViolation extends DomainRuleViolation
{
    private function __construct(
        string $message,
        string $problem,
        int $status,
        private readonly ?string $field = null,
    ) {
        parent::__construct($message, $problem, $status, $field !== null ? ['field' => $field] : []);
    }

    /** The input was understood but is not acceptable (HTTP 422). */
    public static function invalid(string $message, ?string $field = null): self
    {
        return new self($message, 'validation', 422, $field);
    }

    /** The actor is not allowed to do this (HTTP 403). */
    public static function forbidden(string $message, ?string $field = null): self
    {
        return new self($message, 'forbidden', 403, $field);
    }

    /** The thing does not exist, or is not visible to the actor (HTTP 404). */
    public static function notFound(string $message = 'Not found.'): self
    {
        return new self($message, 'not-found', 404);
    }

    /** The current state of the thing does not allow this (HTTP 409). */
    public static function conflict(string $message, ?string $field = null): self
    {
        return new self($message, 'conflict', 409, $field);
    }

    /** The actor is doing this too often (HTTP 429). */
    public static function tooManyRequests(string $message): self
    {
        return new self($message, 'too-many-requests', 429);
    }

    public function field(): ?string
    {
        return $this->field;
    }
}
