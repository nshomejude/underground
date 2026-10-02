<?php

declare(strict_types=1);

namespace Application\ApiProduct\Queries;

final readonly class ListWebhookEndpoints
{
    public function __construct(public int $userId) {}
}
