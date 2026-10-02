<?php

declare(strict_types=1);

namespace Domain\Verification\Events;

final class VerificationRejected extends VerificationEvent
{
    public function __construct(string $kind, int $verificationId, int $memberId, ?int $actor, public readonly string $reasonKey)
    {
        parent::__construct($kind, $verificationId, $memberId, $actor);
    }

    public function type(): string
    {
        return 'verification.rejected.v1';
    }

    public function payload(): array
    {
        return parent::payload() + ['reason' => $this->reasonKey];
    }
}
