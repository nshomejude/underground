<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

use Application\ApiProduct\IssuedSecret;
use Domain\ApiProduct\Exceptions\ApiProductException;
use Illuminate\Support\Str;
use Infrastructure\ApiProduct\Models\WebhookEndpoint;

final class RotateWebhookSecretHandler
{
    public function __invoke(RotateWebhookSecret $command): IssuedSecret
    {
        $endpoint = WebhookEndpoint::query()->where('user_id', $command->userId)->find($command->endpointId)
            ?? throw ApiProductException::notFound('Webhook endpoint');

        $secret = 'whsec_'.Str::random(40);
        $endpoint->forceFill(['secret' => $secret])->save();

        return new IssuedSecret((int) $endpoint->id, $secret);
    }
}
