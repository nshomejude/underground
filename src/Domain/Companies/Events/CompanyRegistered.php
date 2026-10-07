<?php

declare(strict_types=1);

namespace Domain\Companies\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;
use Shared\Events\DomainEvent;

/** companies.company.registered.v1: a company joined the registry (member_id is its owner user). */
final class CompanyRegistered implements DomainEvent
{
    private readonly string $uuid;

    private readonly DateTimeImmutable $occurredAt;

    /** @param list<string> $sectorSlugs */
    public function __construct(
        public readonly int $companyId,
        public readonly int $memberId,
        public readonly string $name,
        public readonly array $sectorSlugs,
        public readonly ?string $region,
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
        return 'companies.company.registered.v1';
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
            'name' => $this->name,
            'sector_slugs' => array_values($this->sectorSlugs),
            'region' => $this->region,
        ];
    }
}
