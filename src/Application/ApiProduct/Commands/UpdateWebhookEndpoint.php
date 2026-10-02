<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

final readonly class UpdateWebhookEndpoint
{
    /** @param  list<string>|null  $events */
    public function __construct(
        public int $userId,
        public int $endpointId,
        public ?string $url = null,
        public ?array $events = null,
        public ?bool $active = null,
        public ?string $description = null,
    ) {}
}
