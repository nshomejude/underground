<?php

declare(strict_types=1);

namespace Domain\Governance\Proposals;

use Shared\Exceptions\DomainRuleViolation;

/** A proposal rule was broken; the message is safe to show. 403 not allowed, 404 not visible, 409 wrong state, 422 invalid. */
final class ProposalRuleViolation extends DomainRuleViolation
{
    public static function forbidden(string $message, string $problem = 'proposal-forbidden'): self
    {
        return new self($message, $problem, 403);
    }

    public static function notFound(string $what = 'Proposal'): self
    {
        return new self("{$what} not found.", 'proposal-not-found', 404);
    }

    public static function conflict(string $message, string $problem = 'proposal-conflict'): self
    {
        return new self($message, $problem, 409);
    }

    public static function invalid(string $message, string $problem = 'proposal-invalid'): self
    {
        return new self($message, $problem, 422);
    }
}
