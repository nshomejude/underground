<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

use Domain\ApiProduct\Exceptions\ApiProductException;
use Infrastructure\ApiProduct\Models\WebhookEndpoint;

final class DeleteWebhookEndpointHandler
{
    public function __invoke(DeleteWebhookEndpoint $command): void
    {
        (WebhookEndpoint::query()->where('user_id', $command->userId)->find($command->endpointId)
            ?? throw ApiProductException::notFound('Webhook endpoint'))->delete();
    }
}
