<?php

declare(strict_types=1);

namespace Domain\Network\Services;

/** Caps how many connection requests one member can send per hour. */
interface ConnectionRequestLimiter
{
    public function tooMany(int $userId, int $perHour): bool;

    public function hit(int $userId): void;
}
