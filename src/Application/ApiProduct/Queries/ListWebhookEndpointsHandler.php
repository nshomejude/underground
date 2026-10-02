<?php

declare(strict_types=1);

namespace Application\ApiProduct\Queries;

use App\Models\User;
use Infrastructure\ApiProduct\Models\WebhookEndpoint;
use Infrastructure\ApiProduct\Webhooks\EventEntitlement;

final class ListWebhookEndpointsHandler
{
    public function __construct(private readonly EventEntitlement $entitlement) {}

    /** @return array<string, mixed> */
    public function __invoke(ListWebhookEndpoints $query): array
    {
        $user = User::query()->findOrFail($query->userId);

        return [
            'endpoints' => WebhookEndpoint::query()->where('user_id', $user->id)->withCount('deliveries')->latest('id')->get(),
            'events' => $this->entitlement->subscribableFor($user),
            'limit' => (int) config('api.webhooks.max_endpoints_per_member', 5),
        ];
    }
}
