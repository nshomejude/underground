<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

use App\Models\User;
use Domain\ApiProduct\Exceptions\ApiProductException;
use Domain\ApiProduct\Webhooks\WebhookUrlGuard;
use Infrastructure\ApiProduct\Models\WebhookEndpoint;
use Infrastructure\ApiProduct\Webhooks\EventEntitlement;

final class UpdateWebhookEndpointHandler
{
    public function __construct(private readonly WebhookUrlGuard $guard, private readonly EventEntitlement $entitlement) {}

    public function __invoke(UpdateWebhookEndpoint $command): void
    {
        $endpoint = WebhookEndpoint::query()->where('user_id', $command->userId)->find($command->endpointId)
            ?? throw ApiProductException::notFound('Webhook endpoint');
        $user = User::query()->findOrFail($command->userId);

        $changes = [];
        if ($command->url !== null) {
            $this->guard->assertSafe($command->url);
            $changes['url'] = $command->url;
        }
        if ($command->events !== null) {
            $changes['events'] = EventSubscription::validated($this->entitlement, $user, $command->events);
        }
        if ($command->active !== null) {
            $changes['active'] = $command->active;
        }
        if ($command->description !== null) {
            $changes['description'] = $command->description;
        }

        $endpoint->forceFill($changes)->save();
    }
}
