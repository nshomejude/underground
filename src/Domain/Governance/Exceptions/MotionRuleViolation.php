<?php

declare(strict_types=1);

namespace Domain\Governance\Exceptions;

use Shared\Exceptions\DomainRuleViolation;

/**
 * A voting rule was broken; the message is safe to show to the member.
 * Status: 403 not allowed, 404 not visible, 409 wrong state, 422 invalid input.
 */
final class MotionRuleViolation extends DomainRuleViolation
{
    public static function forbidden(string $message, string $problem = 'motion-forbidden'): self
    {
        return new self($message, $problem, 403);
    }

    public static function notFound(): self
    {
        return new self('Motion not found.', 'motion-not-found', 404);
    }

    public static function conflict(string $message, string $problem = 'motion-conflict'): self
    {
        return new self($message, $problem, 409);
    }

    public static function invalid(string $message, string $problem = 'motion-invalid'): self
    {
        return new self($message, $problem, 422);
    }
}
