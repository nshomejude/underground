<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

/** Handler returns IssuedSecret (the new signing secret, shown once). */
final readonly class RotateWebhookSecret
{
    public function __construct(public int $userId, public int $endpointId) {}
}
