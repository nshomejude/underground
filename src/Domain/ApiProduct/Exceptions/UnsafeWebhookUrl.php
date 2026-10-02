<?php

declare(strict_types=1);

namespace Domain\ApiProduct\Exceptions;

/** The webhook URL is not allowed (not https, private or loopback target, unresolvable). */
final class UnsafeWebhookUrl extends ApiProductException
{
    public static function because(string $reason): self
    {
        return new self($reason, 'url', 422);
    }
}
