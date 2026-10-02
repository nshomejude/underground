<?php

declare(strict_types=1);

namespace Domain\ApiProduct\Exceptions;

use Domain\Shared\Exceptions\DomainException;

/** Base of every API-product rule violation (keys, scopes, webhooks). */
class ApiProductException extends DomainException
{
    public function __construct(string $message, private readonly ?string $field = null, private readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public static function invalid(string $field, string $message): self
    {
        return new self($message, $field, 422);
    }

    public static function notFound(string $what = 'Resource'): self
    {
        return new self("{$what} not found.", null, 404);
    }

    public function field(): ?string
    {
        return $this->field;
    }

    public function httpStatus(): int
    {
        return $this->status;
    }
}
