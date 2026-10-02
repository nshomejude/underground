<?php

declare(strict_types=1);

namespace Domain\Verification\Exceptions;

final class NotPermitted extends VerificationException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public function httpStatus(): int
    {
        return 403;
    }
}
