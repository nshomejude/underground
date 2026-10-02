<?php

declare(strict_types=1);

namespace Domain\Verification\Events;

final class VerificationSubmitted extends VerificationEvent
{
    public function type(): string
    {
        return 'verification.submitted.v1';
    }
}
