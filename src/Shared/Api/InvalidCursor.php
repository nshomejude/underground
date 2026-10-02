<?php

declare(strict_types=1);

namespace Shared\Api;

use Shared\Exceptions\DomainRuleViolation;

final class InvalidCursor extends DomainRuleViolation
{
    public function __construct()
    {
        parent::__construct('The pagination cursor is invalid.', 'invalid-cursor', 422);
    }
}
