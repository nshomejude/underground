<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Network;

use Domain\Network\Services\ConnectionRequestLimiter;
use Illuminate\Support\Facades\RateLimiter;

final class LaravelConnectionRequestLimiter implements ConnectionRequestLimiter
{
    public function tooMany(int $userId, int $perHour): bool
    {
        return RateLimiter::tooManyAttempts($this->key($userId), $perHour);
    }

    public function hit(int $userId): void
    {
        RateLimiter::hit($this->key($userId), 3600);
    }

    private function key(int $userId): string
    {
        return 'connection-request:'.$userId;
    }
}
