<?php

declare(strict_types=1);

namespace Domain\Verification\Events;

final class CompanyVerified extends VerificationEvent
{
    public function __construct(int $verificationId, int $memberId, ?int $actor, public readonly string $expiresAt)
    {
        parent::__construct('company', $verificationId, $memberId, $actor);
    }

    public function type(): string
    {
        return 'verification.company.verified.v1';
    }

    public function payload(): array
    {
        return parent::payload() + ['expires_at' => $this->expiresAt];
    }
}
