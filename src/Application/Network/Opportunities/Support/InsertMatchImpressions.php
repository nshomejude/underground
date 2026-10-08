<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Support;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Writes one page of match impressions off the request path (MatchImpressionLog queues it). */
final class InsertMatchImpressions implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    /** @param  list<array<string, mixed>>  $rows */
    public function __construct(public readonly array $rows) {}

    public function handle(): void
    {
        try {
            DB::table('match_impressions')->insert($this->rows);
        } catch (Throwable $e) {
            Log::warning('Could not log match impressions.', ['error' => $e->getMessage()]);
        }
    }
}
