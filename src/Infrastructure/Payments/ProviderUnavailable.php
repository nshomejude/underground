<?php

declare(strict_types=1);

namespace Infrastructure\Payments;

use RuntimeException;
use Throwable;

/**
 * A mobile-money provider could not serve the call. $retryable is true for transport
 * failures, timeouts, 5xx, 429 and auth failures (safe to retry later: the adapters are
 * idempotent on our reference); false when the provider rejected the request itself (4xx).
 * Messages never contain credentials, tokens or MSISDNs.
 */
final class ProviderUnavailable extends RuntimeException
{
    public function __construct(
        public readonly string $provider,
        string $message,
        public readonly bool $retryable = true,
        public readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function transport(string $provider, string $operation, ?Throwable $previous = null): self
    {
        return new self($provider, "{$provider}: {$operation} failed: provider unreachable or timed out", true, null, $previous);
    }

    public static function httpError(string $provider, string $operation, int $status): self
    {
        $retryable = $status >= 500 || $status === 401 || $status === 429;

        return new self($provider, "{$provider}: {$operation} failed with HTTP {$status}", $retryable, $status);
    }

    public static function badResponse(string $provider, string $operation, string $why): self
    {
        return new self($provider, "{$provider}: {$operation} returned an unexpected response ({$why})", true);
    }

    public static function misconfigured(string $provider, string $what): self
    {
        return new self($provider, "{$provider}: missing configuration {$what}", false);
    }
}
