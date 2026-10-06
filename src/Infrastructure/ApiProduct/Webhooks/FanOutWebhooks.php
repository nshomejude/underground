<?php

declare(strict_types=1);

namespace Infrastructure\ApiProduct\Webhooks;

use Illuminate\Contracts\Queue\ShouldQueue;
use Infrastructure\ApiProduct\Models\WebhookDelivery;
use Infrastructure\ApiProduct\Models\WebhookEndpoint;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;

/**
 * Listener on OutboxEventPublished: creates one delivery per subscribed, entitled endpoint and queues it.
 * Idempotent twice over: IdempotentListener (once per event uuid) and the unique (endpoint, event uuid) key.
 */
final class FanOutWebhooks implements ShouldQueue
{
    use IdempotentListener;

    public string $queue = 'outbox';

    public function __construct(private readonly EventEntitlement $entitlement) {}

    public function handle(OutboxEventPublished $published): void
    {
        $event = StoredEvent::from($published->event);
        if ($event->uuid === '' || ! array_key_exists($event->type, $this->entitlement->catalogue())) {
            return;
        }

        $created = [];
        $this->once($published, function () use ($event, &$created): void {
            $query = WebhookEndpoint::query()->where('active', true)->with('user');
            if (isset($event->payload['member_id'])) {
                $query->where('user_id', (int) $event->payload['member_id']);
            }

            foreach ($query->get() as $endpoint) {
                if ($endpoint->user === null || ! $endpoint->subscribesTo($event->type) || ! $this->entitlement->allows($endpoint->user, $event)) {
                    continue;
                }

                $delivery = WebhookDelivery::query()->firstOrCreate(
                    ['webhook_endpoint_id' => $endpoint->id, 'event_uuid' => $event->uuid],
                    ['event_type' => $event->type, 'payload' => $event->toBody(), 'status' => 'pending'],
                );
                if ($delivery->wasRecentlyCreated) {
                    $created[] = $delivery->id;
                }
            }
        });

        // Queue after the marker/rows committed, so a worker never sees a half-written fan-out.
        foreach ($created as $id) {
            DeliverWebhook::dispatch($id);
        }
    }
}
