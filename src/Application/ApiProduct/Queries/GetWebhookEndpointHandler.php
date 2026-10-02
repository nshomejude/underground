<?php

declare(strict_types=1);

namespace Application\ApiProduct\Queries;

use App\Models\User;
use Domain\ApiProduct\Exceptions\ApiProductException;
use Infrastructure\ApiProduct\Models\WebhookEndpoint;
use Infrastructure\ApiProduct\Webhooks\EventEntitlement;

final class GetWebhookEndpointHandler
{
    public function __construct(private readonly EventEntitlement $entitlement) {}

    /** @return array<string, mixed> */
    public function __invoke(GetWebhookEndpoint $query): array
    {
        $endpoint = WebhookEndpoint::query()->where('user_id', $query->userId)->find($query->endpointId)
            ?? throw ApiProductException::notFound('Webhook endpoint');

        return [
            'endpoint' => $endpoint,
            'deliveries' => $endpoint->deliveries()->latest('id')->limit($query->limit)->get(),
            'events' => $this->entitlement->subscribableFor(User::query()->findOrFail($query->userId)),
        ];
    }
}
