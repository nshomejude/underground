<?php

declare(strict_types=1);

namespace Domain\ApiProduct\Webhooks;

/** Exponential backoff schedule for webhook retries. */
final class RetryBackoff
{
    /**
     * Seconds to wait before the next attempt, or null when attempts are exhausted.
     *
     * @param  int  $failedAttempts  attempts made so far (all failed), >= 1
     * @param  list<int>  $schedule  delay in seconds after the 1st, 2nd, ... failure
     */
    public static function delayAfter(int $failedAttempts, int $maxAttempts, array $schedule): ?int
    {
        if ($failedAttempts >= $maxAttempts || $schedule === []) {
            return null;
        }

        return (int) ($schedule[min($failedAttempts, count($schedule)) - 1]);
    }
}
