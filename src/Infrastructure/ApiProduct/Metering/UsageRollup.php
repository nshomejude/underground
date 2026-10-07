<?php

declare(strict_types=1);

namespace Infrastructure\ApiProduct\Metering;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Infrastructure\ApiProduct\Models\ApiUsage;
use Infrastructure\ApiProduct\Models\ApiUsageDaily;

/** Rolls raw per-request rows up into one row per day, key and endpoint. Idempotent per day. */
final class UsageRollup
{
    public const RETAIN_RAW_DAYS = 40;

    private const PRUNE_BATCH = 10000;

    /** @return int number of rollup rows written */
    public function rollUp(CarbonImmutable $day): int
    {
        $start = $day->startOfDay();
        $end = $start->addDay();

        $rows = ApiUsage::query()
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->groupBy('token_id', 'user_id', 'method', 'endpoint')
            ->selectRaw('token_id, user_id, method, endpoint, COUNT(*) as requests, SUM(CASE WHEN status >= 400 THEN 1 ELSE 0 END) as errors, AVG(latency_ms) as avg_latency, MAX(latency_ms) as max_latency')
            ->get();

        DB::transaction(function () use ($day, $rows): void {
            ApiUsageDaily::query()->whereDate('date', $day->toDateString())->delete();
            foreach ($rows as $r) {
                ApiUsageDaily::query()->create([
                    'date' => $day->toDateString(),
                    'token_id' => $r->token_id,
                    'user_id' => $r->user_id,
                    'method' => $r->method,
                    'endpoint' => $r->endpoint,
                    'requests' => (int) $r->requests,
                    'errors' => (int) $r->errors,
                    'avg_latency_ms' => (int) round((float) $r->avg_latency),
                    'max_latency_ms' => (int) $r->max_latency,
                ]);
            }
        });

        return $rows->count();
    }

    /** Raw rows older than the retention window (the monthly quota only needs the current month). */
    public function pruneRaw(): int
    {
        // Batched by id so one run never holds a multi-million-row DELETE (locks, WAL burst, vacuum lag).
        $cutoff = CarbonImmutable::now()->subDays(self::RETAIN_RAW_DAYS)->startOfDay();
        $deleted = 0;

        do {
            $ids = ApiUsage::query()->where('created_at', '<', $cutoff)->orderBy('id')->limit(self::PRUNE_BATCH)->pluck('id');
            $n = $ids->isEmpty() ? 0 : ApiUsage::query()->whereKey($ids->all())->delete();
            $deleted += $n;
        } while ($n === self::PRUNE_BATCH);

        return $deleted;
    }
}
