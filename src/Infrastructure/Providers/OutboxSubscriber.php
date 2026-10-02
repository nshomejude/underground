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
use Shared\Events\OutboxEventPublished;

/**
 * Routes an outbox event published by `outbox:relay` to the Governance listeners by its versioned type
 * name. Delivery is at-least-once; each listener is idempotent per (event uuid, recipient).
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

        foreach (self::LISTENERS[$event->type()] ?? [] as $listener) {
            ($this->container->make($listener))($event->uuid(), $event->payload());
        }
    }
}
