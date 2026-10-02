<?php

declare(strict_types=1);

namespace Application\ApiProduct\Queries;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Infrastructure\ApiProduct\Metering\UsageMeter;
use Infrastructure\ApiProduct\Models\ApiUsage;
use Infrastructure\ApiProduct\Models\ApiUsageDaily;

final class GetApiUsageHandler
{
    public function __construct(private readonly UsageMeter $meter) {}

    /** @return array<string, mixed> */
    public function __invoke(GetApiUsage $query): array
    {
        $user = User::query()->findOrFail($query->userId);
        $today = CarbonImmutable::today();
        $from = $today->subDays($query->days - 1);

        // Completed days come from the daily rollup; today is aggregated live from the raw rows.
        $daily = ApiUsageDaily::query()->where('user_id', $user->id)->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<', $today->toDateString())
            ->selectRaw('date, SUM(requests) as requests, SUM(errors) as errors')->groupBy('date')->orderBy('date')->get();
        $series = [];
        for ($d = $from; $d <= $today; $d = $d->addDay()) {
            $series[$d->toDateString()] = ['date' => $d->toDateString(), 'requests' => 0, 'errors' => 0];
        }
        foreach ($daily as $row) {
            $key = $row->date instanceof \DateTimeInterface ? $row->date->format('Y-m-d') : substr((string) $row->date, 0, 10);
            if (isset($series[$key])) {
                $series[$key] = ['date' => $key, 'requests' => (int) $row->requests, 'errors' => (int) $row->errors];
            }
        }
        $live = ApiUsage::query()->where('user_id', $user->id)->where('created_at', '>=', $today)
            ->selectRaw('COUNT(*) as requests, SUM(CASE WHEN status >= 400 THEN 1 ELSE 0 END) as errors')->first();
        $series[$today->toDateString()] = ['date' => $today->toDateString(), 'requests' => (int) ($live->requests ?? 0), 'errors' => (int) ($live->errors ?? 0)];

        // Breakdown for the current month by key and endpoint (raw rows are kept 40 days, covering the month).
        $month = $this->meter->monthStart();
        $byEndpoint = ApiUsage::query()->where('user_id', $user->id)->where('created_at', '>=', $month)
            ->selectRaw('method, endpoint, COUNT(*) as requests, SUM(CASE WHEN status >= 400 THEN 1 ELSE 0 END) as errors, AVG(latency_ms) as avg_latency')
            ->groupBy('method', 'endpoint')->orderByDesc(DB::raw('COUNT(*)'))->limit(20)->get()
            ->map(fn ($r) => ['method' => $r->method, 'endpoint' => $r->endpoint, 'requests' => (int) $r->requests, 'errors' => (int) $r->errors, 'avg_latency_ms' => (int) round((float) $r->avg_latency)])->all();

        $names = $user->tokens()->pluck('name', 'id');
        $byKey = ApiUsage::query()->where('user_id', $user->id)->where('created_at', '>=', $month)
            ->selectRaw('token_id, COUNT(*) as requests')->groupBy('token_id')->orderByDesc(DB::raw('COUNT(*)'))->get()
            ->map(fn ($r) => ['name' => $names[$r->token_id] ?? 'Deleted key', 'requests' => (int) $r->requests])->all();

        $quota = $this->meter->quota($user);
        $used = $this->meter->used($user);

        return [
            'tier' => $this->meter->tier($user),
            'quota' => $quota,
            'used' => $used,
            'remaining' => max(0, $quota - $used),
            'percent' => $quota > 0 ? min(100, (int) round($used / $quota * 100)) : 0,
            'resets_on' => $month->addMonth()->format('j F Y'),
            'month' => $month->format('F Y'),
            'series' => array_values($series),
            'by_endpoint' => $byEndpoint,
            'by_key' => $byKey,
            'rate_per_minute' => (int) config('api.rate_per_minute.'.$this->meter->tier($user), 0),
        ];
    }
}
