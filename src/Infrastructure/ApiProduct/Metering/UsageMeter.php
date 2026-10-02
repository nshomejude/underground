<?php

declare(strict_types=1);

namespace Infrastructure\ApiProduct\Metering;

use App\Models\User;
use App\Services\MemberAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Infrastructure\ApiProduct\Models\ApiUsage;

/** Per-key usage recording and the monthly quota counter (per member, across all their keys). */
final class UsageMeter
{
    public function __construct(private readonly MemberAccess $access) {}

    public function tier(User $user): string
    {
        return $this->access->tierSlug($user) ?? 'none';
    }

    /** Monthly request quota for the member's tier rank (config api.monthly_quota). */
    public function quota(User $user): int
    {
        $quotas = (array) config('api.monthly_quota', []);

        return (int) ($quotas[$this->access->tierRank($user)] ?? $quotas[1] ?? 10_000);
    }

    public function ratePerMinute(User $user): int
    {
        return (int) config('api.rate_limits.'.$this->access->tierRank($user), config('api.rate_limits.1', 60));
    }

    public function monthStart(): CarbonImmutable
    {
        return CarbonImmutable::now()->startOfMonth();
    }

    public function secondsUntilReset(): int
    {
        return max(1, (int) CarbonImmutable::now()->diffInSeconds($this->monthStart()->addMonth(), true));
    }

    public function used(User $user): int
    {
        $key = $this->key($user);
        Cache::add($key, $this->seed($user), $this->secondsUntilReset() + 3600);

        return (int) Cache::get($key, 0);
    }

    public function increment(User $user): void
    {
        $this->used($user); // make sure the counter exists (seeded from the table)
        Cache::increment($this->key($user));
    }

    public function record(?int $tokenId, int $userId, string $method, string $endpoint, int $status, int $latencyMs): void
    {
        ApiUsage::query()->create([
            'token_id' => $tokenId,
            'user_id' => $userId,
            'method' => strtoupper($method),
            'endpoint' => mb_substr($endpoint, 0, 191),
            'status' => $status,
            'latency_ms' => max(0, $latencyMs),
            'created_at' => now(),
        ]);
    }

    private function key(User $user): string
    {
        return 'api:quota:'.$user->getKey().':'.$this->monthStart()->format('Ym');
    }

    /** Requests already served this month (blocked 429s do not count against the quota). */
    private function seed(User $user): int
    {
        return ApiUsage::query()->where('user_id', $user->getKey())
            ->where('created_at', '>=', $this->monthStart())->where('status', '!=', 429)->count();
    }
}
