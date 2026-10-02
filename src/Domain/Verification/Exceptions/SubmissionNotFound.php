<?php

declare(strict_types=1);

namespace Domain\Verification\Exceptions;

final class SubmissionNotFound extends VerificationException
{
    public static function forKind(string $kind): self
    {
        return new self("Unknown verification type [{$kind}].");
    }

    public static function forId(string $kind, int $id): self
    {
        return new self("Verification {$kind} #{$id} was not found.");
    }

    public static function noFile(string $slot): self
    {
        return new self("No file in slot [{$slot}].");
    }

    public function httpStatus(): int
    {
        return 404;
    }
}
