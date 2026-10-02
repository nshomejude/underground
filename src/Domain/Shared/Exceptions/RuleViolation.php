<?php

declare(strict_types=1);

namespace Domain\Shared\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * A business rule said no. It carries the HTTP status the violation maps to
 * (so an API error renderer can build problem+json from it) and, for input
 * problems, the field it concerns (so the Blade UI can show it beside the field).
 */
final class RuleViolation extends DomainException implements HttpExceptionInterface
{
    private function __construct(
        string $message,
        private readonly int $status,
        private readonly ?string $field = null,
    ) {
        parent::__construct($message);
    }

    /** The input was understood but is not acceptable (HTTP 422). */
    public static function invalid(string $message, ?string $field = null): self
    {
        return new self($message, 422, $field);
    }

    /** The actor is not allowed to do this (HTTP 403). */
    public static function forbidden(string $message, ?string $field = null): self
    {
        return new self($message, 403, $field);
    }

    /** The thing does not exist, or is not visible to the actor (HTTP 404). */
    public static function notFound(string $message = 'Not found.'): self
    {
        return new self($message, 404);
    }

    /** The current state of the thing does not allow this (HTTP 409). */
    public static function conflict(string $message, ?string $field = null): self
    {
        return new self($message, 409, $field);
    }

    /** The actor is doing this too often (HTTP 429). */
    public static function tooManyRequests(string $message): self
    {
        return new self($message, 429);
    }

    public function field(): ?string
    {
        return $this->field;
    }

    public function getStatusCode(): int
    {
        return $this->status;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return [];
    }
}
