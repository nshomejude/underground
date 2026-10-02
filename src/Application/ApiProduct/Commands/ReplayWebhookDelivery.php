<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

/** Manually re-send a delivery (any status) to its endpoint. */
final readonly class ReplayWebhookDelivery
{
    public function __construct(public int $userId, public int $deliveryId) {}
}
