<?php

declare(strict_types=1);

namespace Infrastructure\ApiProduct\Webhooks;

use Domain\ApiProduct\Exceptions\UnsafeWebhookUrl;
use Domain\ApiProduct\Webhooks\RetryBackoff;
use Domain\ApiProduct\Webhooks\WebhookSignature;
use Domain\ApiProduct\Webhooks\WebhookUrlGuard;
use Illuminate\Support\Facades\Http;
use Infrastructure\ApiProduct\Models\WebhookDelivery;

/** Makes one delivery attempt and schedules the next (exponential backoff) or gives up. */
final class WebhookSender
{
    public function __construct(private readonly WebhookUrlGuard $guard) {}

    public function attempt(WebhookDelivery $delivery): void
    {
        if ($delivery->status === 'delivered') {
            return; // at-least-once upstream: never deliver twice
        }

        $endpoint = $delivery->endpoint;
        if ($endpoint === null || ! $endpoint->active) {
            $delivery->forceFill(['status' => 'failed', 'next_attempt_at' => null, 'last_error' => 'Endpoint is disabled or was removed.'])->save();

            return;
        }

        $attempts = $delivery->attempts + 1;
        $started = hrtime(true);
        $status = null;
        $error = null;
        $retryable = true;

        try {
            $target = $this->guard->assertSafe($endpoint->url);
            $timestamp = time();
            $body = $delivery->payload;

            $options = ['allow_redirects' => false];
            if (defined('CURLOPT_RESOLVE')) {
                // Pin the connection to the addresses we just validated (defeats DNS rebinding).
                $options['curl'] = [CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.implode(',', $target['ips'])]];
            }

            $headers = [
                'User-Agent' => 'FECAPME-Webhooks/1.0',
                'X-FECAPME-Event' => $delivery->event_type,
                'X-FECAPME-Event-Id' => $delivery->event_uuid,
                'X-FECAPME-Delivery' => (string) $delivery->id,
                'X-FECAPME-Signature' => WebhookSignature::header($endpoint->secret, $timestamp, $body),
            ];
            if ((bool) config('api.webhooks.legacy_headers', true)) {
                // Deprecated: receivers built before the platform was renamed to FECAPME verify
                // the old X-Underground-* names. They carry identical values and will be dropped
                // once api.webhooks.legacy_headers is switched off (see docs/api/webhooks.md).
                foreach (['Event', 'Event-Id', 'Delivery', 'Signature'] as $suffix) {
                    $headers['X-Underground-'.$suffix] = $headers['X-FECAPME-'.$suffix];
                }
            }

            $response = Http::withHeaders($headers)->withBody($body, 'application/json')
                ->timeout((int) config('api.webhooks.timeout_seconds', 10))
                ->withOptions($options)
                ->post($endpoint->url);

            $status = $response->status();
            if (! $response->successful()) {
                $error = 'Receiver answered HTTP '.$status.'.';
            }
        } catch (UnsafeWebhookUrl $e) {
            $error = $e->getMessage();
            $retryable = false;
        } catch (\Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 400);
        }

        $latency = (int) round((hrtime(true) - $started) / 1_000_000);
        $common = ['attempts' => $attempts, 'last_attempt_at' => now(), 'last_status_code' => $status, 'last_latency_ms' => $latency];

        if ($error === null) {
            $delivery->forceFill($common + ['status' => 'delivered', 'delivered_at' => now(), 'next_attempt_at' => null, 'last_error' => null])->save();

            return;
        }

        $delay = $retryable
            ? RetryBackoff::delayAfter($attempts, (int) config('api.webhooks.max_attempts', 6), (array) config('api.webhooks.backoff', [60, 300, 1800, 7200, 21600]))
            : null;

        if ($delay === null) {
            $delivery->forceFill($common + ['status' => 'failed', 'next_attempt_at' => null, 'last_error' => $error])->save();

            return;
        }

        $delivery->forceFill($common + ['status' => 'retrying', 'next_attempt_at' => now()->addSeconds($delay), 'last_error' => $error])->save();
        DeliverWebhook::dispatch($delivery->id)->delay($delay);
    }
}
