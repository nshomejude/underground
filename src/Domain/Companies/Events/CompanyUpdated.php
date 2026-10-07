<?php

declare(strict_types=1);

namespace Domain\Companies\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;
use Shared\Events\DomainEvent;

/**
 * companies.company.updated.v1: anything about the company changed (profile, sectors, catalogue,
 * people, branches, documents, users or status). The contract payload is company_id + member_id;
 * `changed` names the part that changed and is informational.
 */
final class CompanyUpdated implements DomainEvent
{
    private readonly string $uuid;

    private readonly DateTimeImmutable $occurredAt;

    public function __construct(
        public readonly int $companyId,
        public readonly ?int $memberId,
        public readonly string $changed,
        public readonly ?int $actorId = null,
    ) {
        $this->uuid = (string) Str::uuid();
        $this->occurredAt = new DateTimeImmutable;
    }

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function type(): string
    {
        return 'companies.company.updated.v1';
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function aggregateType(): string
    {
        return 'company';
    }

    public function aggregateId(): string
    {
        return (string) $this->companyId;
    }

    public function actorId(): ?string
    {
        return $this->actorId === null ? null : (string) $this->actorId;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'company_id' => $this->companyId,
            'member_id' => $this->memberId,
            'changed' => $this->changed,
        ];
    }
}
