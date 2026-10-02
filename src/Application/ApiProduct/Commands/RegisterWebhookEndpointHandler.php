<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

use App\Models\User;
use Application\ApiProduct\IssuedSecret;
use Domain\ApiProduct\Exceptions\ApiProductException;
use Domain\ApiProduct\Webhooks\WebhookUrlGuard;
use Illuminate\Support\Str;
use Infrastructure\ApiProduct\Models\WebhookEndpoint;
use Infrastructure\ApiProduct\Webhooks\EventEntitlement;
use Shared\Api\ScopePolicy;

final class RegisterWebhookEndpointHandler
{
    public function __construct(
        private readonly WebhookUrlGuard $guard,
        private readonly EventEntitlement $entitlement,
        private readonly ScopePolicy $scopes,
    ) {}

    public function __invoke(RegisterWebhookEndpoint $command): IssuedSecret
    {
        $user = User::query()->findOrFail($command->userId);

        if (! in_array('webhooks:manage', $this->scopes->allowedFor($user), true)) {
            throw ApiProductException::invalid('url', 'Webhooks are not available to you.');
        }
        $limit = (int) config('api.webhooks.max_endpoints_per_member', 5);
        if (WebhookEndpoint::query()->where('user_id', $user->id)->count() >= $limit) {
            throw ApiProductException::invalid('url', "You can register up to {$limit} endpoints.");
        }

        $this->guard->assertSafe($command->url);
        $events = EventSubscription::validated($this->entitlement, $user, $command->events);

        $secret = 'whsec_'.Str::random(40);
        $endpoint = WebhookEndpoint::query()->create([
            'user_id' => $user->id,
            'url' => $command->url,
            'description' => $command->description,
            'secret' => $secret,
            'events' => $events,
            'active' => true,
        ]);

        return new IssuedSecret((int) $endpoint->id, $secret);
    }
}
