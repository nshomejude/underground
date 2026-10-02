<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

/** Register a webhook endpoint. Handler returns IssuedSecret (the signing secret, shown once). */
final readonly class RegisterWebhookEndpoint
{
    /** @param  list<string>  $events */
    public function __construct(public int $userId, public string $url, public array $events, public ?string $description = null) {}
}
