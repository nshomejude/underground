<?php

declare(strict_types=1);

namespace Infrastructure\Payments;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Shared HTTP plumbing for the provider adapters: timeouts, retry on CONNECT errors only
 * (never on HTTP responses, so a 5xx is not replayed blindly), redacted logging and
 * mapping of transport failures to ProviderUnavailable.
 */
final class ProviderHttp
{
    /**
     * @param  array<string, mixed>  $config  the provider's config/payments.php block
     */
    public function __construct(private readonly string $provider, private readonly array $config) {}

    public function client(): PendingRequest
    {
        return Http::acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 20))
            ->connectTimeout((int) ($this->config['connect_timeout'] ?? 5))
            ->retry(
                max(1, 1 + (int) ($this->config['retries'] ?? 0)),
                (int) ($this->config['retry_sleep_ms'] ?? 200),
                fn (Throwable $e): bool => $e instanceof ConnectionException,
                throw: false,
            );
    }

    /**
     * Runs one provider call and logs it (operation, HTTP status, duration only).
     *
     * @param  Closure(PendingRequest): Response  $call
     */
    public function send(string $operation, Closure $call): Response
    {
        $started = microtime(true);
        try {
            $response = $call($this->client());
        } catch (ConnectionException $e) {
            $this->logger()->warning('payments.provider.unreachable', [
                'provider' => $this->provider,
                'operation' => $operation,
                'ms' => (int) ((microtime(true) - $started) * 1000),
            ]);

            throw ProviderUnavailable::transport($this->provider, $operation, $e);
        }

        $this->logger()->info('payments.provider.call', [
            'provider' => $this->provider,
            'operation' => $operation,
            'status' => $response->status(),
            'ms' => (int) ((microtime(true) - $started) * 1000),
        ]);

        return $response;
    }

    /**
     * @return array<mixed>
     */
    public function redactedJson(Response $response): array
    {
        $json = $response->json();

        return is_array($json) ? Redactor::redact($json) : [];
    }

    private function logger(): LoggerInterface
    {
        $channel = $this->config['log_channel'] ?? null;

        return $channel ? Log::channel($channel) : Log::getLogger();
    }
}
