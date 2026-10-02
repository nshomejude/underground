<?php

declare(strict_types=1);

namespace Application\ApiProduct\Queries;

/** One endpoint with its delivery log. */
final readonly class GetWebhookEndpoint
{
    public function __construct(public int $userId, public int $endpointId, public int $limit = 50) {}
}
