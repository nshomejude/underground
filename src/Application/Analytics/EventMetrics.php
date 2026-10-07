<?php

declare(strict_types=1);

namespace Application\Analytics;

use Illuminate\Support\Facades\DB;
use Shared\Events\DomainEvent;

/** Maps an outbox event to a (metric, bucket, currency, amount) increment of analytics_daily_events. */
final class EventMetrics
{
    /** @param array<string, mixed> $payload */
    public function tracks(string $type, array $payload = []): bool
    {
        return $this->metricFor($type, $payload) !== null;
    }

    public function record(DomainEvent $event): void
    {
        $payload = $event->payload();
        $spec = $this->metricFor($event->type(), $payload);

        if ($spec === null) {
            return;
        }

        [$metric, $bucketKey, $amountKey] = $spec;

        $this->increment(
            $event->occurredAt()->format('Y-m-d'),
            $metric,
            $bucketKey === null ? '' : mb_substr((string) ($payload[$bucketKey] ?? ''), 0, 96),
            $amountKey === null ? '' : strtoupper(mb_substr((string) ($payload['currency'] ?? ''), 0, 3)),
            $amountKey === null ? 0 : (int) ($payload[$amountKey] ?? 0),
        );
    }

    public function increment(string $date, string $metric, string $bucket, string $currency, int $amount): void
    {
        $key = ['date' => $date, 'metric' => $metric, 'bucket' => $bucket, 'currency' => $currency];

        DB::table('analytics_daily_events')->insertOrIgnore($key + ['count' => 0, 'amount_minor' => 0]);
        DB::table('analytics_daily_events')->where($key)->update([
            'count' => DB::raw('count + 1'),
            'amount_minor' => DB::raw('amount_minor + '.$amount),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{0: string, 1: ?string, 2: ?string}|null
     */
    private function metricFor(string $type, array $payload): ?array
    {
        // A won deal is the only stage change worth a metric (its value is the pipeline that closed).
        if ($type === 'network.opportunity.stage_changed.v1') {
            return ($payload['to'] ?? null) === 'won' ? ['network.opportunities_won', null, 'value_minor'] : null;
        }

        $spec = ((array) config('analytics.event_metrics', []))[$type] ?? null;

        return is_array($spec) ? [(string) $spec[0], $spec[1] ?? null, $spec[2] ?? null] : null;
    }
}
