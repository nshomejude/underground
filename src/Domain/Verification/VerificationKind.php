<?php

declare(strict_types=1);

namespace Domain\Verification;

use Domain\Verification\Exceptions\SubmissionNotFound;

enum VerificationKind: string
{
    case Identity = 'identity';
    case Company = 'company';

    public static function fromRoute(string $value): self
    {
        return self::tryFrom($value) ?? throw SubmissionNotFound::forKind($value);
    }
}
