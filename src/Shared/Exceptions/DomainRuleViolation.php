<?php

declare(strict_types=1);

namespace Shared\Exceptions;

use DomainException;

/**
 * Throw (or extend) for business-rule failures. Rendered on /api/* as an RFC 7807
 * problem with the given HTTP status and a machine-readable problem slug.
 */
class DomainRuleViolation extends DomainException
{
    /** @param array<string, mixed> $extensions */
    public function __construct(
        string $message,
        private readonly string $problem = 'domain-rule-violation',
        private readonly int $status = 422,
        private readonly array $extensions = [],
    ) {
        parent::__construct($message);
    }

    public function problem(): string
    {
        return $this->problem;
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, mixed> */
    public function extensions(): array
    {
        return $this->extensions;
    }
}
