<?php

declare(strict_types=1);

namespace Domain\Verification\Exceptions;

use Domain\Shared\Exceptions\DomainException;

/** Base of every Verification rule violation; carries the HTTP meaning the interfaces translate it to. */
abstract class VerificationException extends DomainException
{
    abstract public function httpStatus(): int;

    /** Field the message belongs to, for form errors (null when general). */
    public function field(): ?string
    {
        return null;
    }
}
