<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

use Domain\ApiProduct\Exceptions\ApiProductException;
use Infrastructure\ApiProduct\Models\WebhookDelivery;
use Infrastructure\ApiProduct\Webhooks\DeliverWebhook;

final class ReplayWebhookDeliveryHandler
{
    public function __invoke(ReplayWebhookDelivery $command): void
    {
        $delivery = WebhookDelivery::query()
            ->whereHas('endpoint', fn ($q) => $q->where('user_id', $command->userId))
            ->find($command->deliveryId) ?? throw ApiProductException::notFound('Delivery');

        $delivery->forceFill([
            'status' => 'pending',
            'attempts' => 0,
            'next_attempt_at' => null,
            'delivered_at' => null,
            'last_error' => null,
        ])->save();

        DeliverWebhook::dispatch($delivery->id);
    }
}
