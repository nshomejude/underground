<?php

declare(strict_types=1);

namespace Infrastructure\ApiProduct\Webhooks;

use Shared\Events\DomainEvent;

/**
 * The fields of a published outbox event that webhooks need, whatever shape the relay hands us
 * (a DomainEvent, a stored-row object or an array).
 */
final readonly class StoredEvent
{
    /** @param  array<string, mixed>  $payload */
    public function __construct(
        public string $uuid,
        public string $type,
        public array $payload,
        public string $occurredAt,
        public string $aggregateType = '',
        public string $aggregateId = '',
    ) {}

    public static function from(mixed $event): self
    {
        if ($event instanceof DomainEvent) {
            return new self($event->uuid(), $event->type(), $event->payload(), $event->occurredAt()->format(DATE_ATOM), $event->aggregateType(), $event->aggregateId());
        }

        $get = static fn (string ...$keys): mixed => collect($keys)
            ->map(fn ($k) => is_array($event) ? ($event[$k] ?? null) : ($event->{$k} ?? null))
            ->first(fn ($v) => $v !== null);

        $payload = $get('payload');
        if (is_string($payload)) {
            $payload = json_decode($payload, true) ?: [];
        }
        $occurred = $get('occurred_at', 'occurredAt');

        return new self(
            (string) $get('uuid', 'id'),
            (string) $get('type'),
            (array) $payload,
            $occurred instanceof \DateTimeInterface ? $occurred->format(DATE_ATOM) : (string) ($occurred ?? now()->toIso8601String()),
            (string) ($get('aggregate_type', 'aggregateType') ?? ''),
            (string) ($get('aggregate_id', 'aggregateId') ?? ''),
        );
    }

    /** The exact JSON body that is signed and sent. */
    public function toBody(): string
    {
        return (string) json_encode([
            'id' => $this->uuid,
            'type' => $this->type,
            'created_at' => $this->occurredAt,
            'data' => (object) $this->payload,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
