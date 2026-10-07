<?php

declare(strict_types=1);

namespace Tests\Feature\ApiProduct;

use App\Models\User;
use Domain\ApiProduct\Webhooks\HostResolver;
use Shared\Events\DomainEvent;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\Outbox;
use Shared\Outbox\StoredEvent;
use Tests\Feature\Messaging\MessagingTestCase;

abstract class ApiProductTestCase extends MessagingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // No network in tests: hostnames resolve to a fixed public address, except "internal.example.com".
        $this->app->bind(HostResolver::class, fn () => new class implements HostResolver
        {
            public function resolve(string $host): array
            {
                return $host === 'internal.example.com' ? ['10.0.0.9'] : ['93.184.216.34'];
            }
        });
    }

    /** An approved, email-verified member. */
    protected function approved(string $name = 'Key Holder', string $tier = 'institutional-partner'): User
    {
        $user = $this->member($name, $tier);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    /** What the outbox relay dispatches: the event as stored. */
    protected function published(DomainEvent $event): OutboxEventPublished
    {
        return new OutboxEventPublished(new StoredEvent(
            $event->uuid(), $event->type(), Outbox::versionOf($event->type()), $event->aggregateType(),
            $event->aggregateId(), $event->actorId(), $event->payload(), $event->occurredAt(),
        ));
    }

    /** @param  list<string>  $scopes */
    protected function token(User $user, array $scopes = ['verification:read'], string $name = 'test key'): string
    {
        return $user->createToken($name, $scopes)->plainTextToken;
    }

    /** Call the API as the holder of $token (Sanctum caches the resolved guard user between requests in one test). */
    protected function api(?string $token = null): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $token === null ? $this : $this->withToken($token);
    }
}
