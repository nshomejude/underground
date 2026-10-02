<?php

declare(strict_types=1);

namespace Domain\Network\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;
use Shared\Events\DomainEvent;

/** network.connection.accepted.v1: the addressee accepted; the two members are now connected. */
final class ConnectionAccepted implements DomainEvent
{
    private readonly string $uuid;

    private readonly DateTimeImmutable $occurredAt;

    public function __construct(
        public readonly int $connectionId,
        public readonly int $requesterId,
        public readonly int $addresseeId,
        public readonly string $kind,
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
        return 'network.connection.accepted.v1';
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function aggregateType(): string
    {
        return 'connection';
    }

    public function aggregateId(): string
    {
        return (string) $this->connectionId;
    }

    public function actorId(): ?string
    {
        return (string) $this->addresseeId;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'connection_id' => $this->connectionId,
            'requester_id' => $this->requesterId,
            'addressee_id' => $this->addresseeId,
            'kind' => $this->kind,
        ];
    }
}
