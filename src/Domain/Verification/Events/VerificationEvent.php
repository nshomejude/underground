<?php

declare(strict_types=1);

namespace Domain\Verification\Events;

use Illuminate\Support\Str;
use Shared\Events\DomainEvent;

/**
 * Shared shape of the Verification events. Implements the core's DomainEvent contract directly
 * (rather than extending BaseDomainEvent) so it does not depend on that class's constructor.
 * Payloads never carry personal data, only ids and status.
 */
abstract class VerificationEvent implements DomainEvent
{
    private readonly string $uuid;

    private readonly \DateTimeImmutable $occurredAt;

    public function __construct(
        public readonly string $kind,
        public readonly int $verificationId,
        public readonly int $memberId,
        public readonly ?int $actor = null,
    ) {
        $this->uuid = (string) Str::uuid();
        $this->occurredAt = new \DateTimeImmutable;
    }

    abstract public function type(): string;

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function aggregateType(): string
    {
        return $this->kind === 'company' ? 'CompanyVerification' : 'IdentityVerification';
    }

    public function aggregateId(): string
    {
        return (string) $this->verificationId;
    }

    public function actorId(): ?string
    {
        return $this->actor === null ? null : (string) $this->actor;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'kind' => $this->kind,
            'verification_id' => $this->verificationId,
            'member_id' => $this->memberId,
        ];
    }
}
