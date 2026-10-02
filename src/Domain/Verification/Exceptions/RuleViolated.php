<?php

declare(strict_types=1);

namespace Domain\Verification\Exceptions;

/** A business rule was broken (incomplete submission, wrong state). HTTP 422. */
final class RuleViolated extends VerificationException
{
    public function __construct(string $message, private readonly ?string $field = null)
    {
        parent::__construct($message);
    }

    public static function on(string $field, string $message): self
    {
        return new self($message, $field);
    }

    public function field(): ?string
    {
        return $this->field;
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
