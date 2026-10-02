<?php

declare(strict_types=1);

namespace Shared\Bus;

use Shared\Exceptions\DomainRuleViolation;

final class IdempotencyConflict extends DomainRuleViolation
{
    public static function reused(): self
    {
        return new self('This Idempotency-Key was already used with a different request.', 'idempotency-key-reused', 422);
    }

    public static function inProgress(): self
    {
        return new self('A request with this Idempotency-Key is still being processed.', 'idempotency-key-in-progress', 409);
    }
}
