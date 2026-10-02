<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use Domain\Governance\Events\MotionClosed;
use Domain\Governance\Events\MotionClosingSoon;
use Domain\Governance\Events\MotionOpened;
use Illuminate\Contracts\Container\Container;
use Infrastructure\Governance\Listeners\NotifyMembersMotionClosingSoon;
use Infrastructure\Governance\Listeners\NotifyMembersMotionOpened;
use Infrastructure\Governance\Listeners\NotifyParticipantsMotionClosed;
use Shared\Events\DomainEvent;
use Shared\Events\OutboxEventPublished;

/**
 * Routes a published outbox event to the Governance/Messaging listeners by its versioned type name.
 * Listeners get only the event uuid and payload, so they work the same for a live event object and for
 * a row re-read from `outbox_events`. This is the single place to adapt if the relay dispatches differently.
 */
final class OutboxSubscriber
{
    /** @var array<string, list<class-string>> */
    public const LISTENERS = [
        MotionOpened::TYPE => [NotifyMembersMotionOpened::class],
        MotionClosingSoon::TYPE => [NotifyMembersMotionClosingSoon::class],
        MotionClosed::TYPE => [NotifyParticipantsMotionClosed::class],
    ];

    public function __construct(private readonly Container $container) {}

    public function handle(OutboxEventPublished $published): void
    {
        $event = $published->event;

        [$type, $uuid, $payload] = match (true) {
            $event instanceof DomainEvent => [$event->type(), $event->uuid(), $event->payload()],
            is_array($event) => [$event['type'] ?? '', $event['uuid'] ?? $event['id'] ?? '', $this->payloadOf($event['payload'] ?? [])],
            is_object($event) => [(string) ($event->type ?? ''), (string) ($event->uuid ?? $event->id ?? ''), $this->payloadOf($event->payload ?? [])],
            default => ['', '', []],
        };

        foreach (self::LISTENERS[$type] ?? [] as $listener) {
            ($this->container->make($listener))((string) $uuid, $payload);
        }
    }

    /** @return array<string, mixed> */
    private function payloadOf(mixed $payload): array
    {
        return is_string($payload) ? (json_decode($payload, true) ?: []) : (array) $payload;
    }
}
