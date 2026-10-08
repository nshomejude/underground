<?php

declare(strict_types=1);

namespace Application\Investment\Support;

use Illuminate\Support\Facades\DB;

/**
 * Partner-safe growth aggregates, rebuilt on a schedule. Partners never read live data: a single
 * new submission only shows up at the next rebuild, together with every other change since.
 */
final class GrowthSnapshots
{
    public const GROUPS = ['sector', 'region', 'size_band'];

    public function __construct(private readonly GrowthAggregator $aggregator) {}

    /** Rebuilds every grouping for every reported year. Returns the number of snapshots written. */
    public function rebuild(): int
    {
        $reports = $this->aggregator->reports();
        $years = $this->aggregator->years($reports);
        $now = now();
        $written = 0;

        DB::transaction(function () use ($reports, $years, $now, &$written): void {
            DB::table('growth_snapshots')->delete();

            foreach (self::GROUPS as $group) {
                foreach ($years as $year) {
                    DB::table('growth_snapshots')->insert([
                        'group_by' => $group,
                        'fiscal_year' => $year,
                        'payload' => json_encode($this->aggregator->buckets($group, $year, suppress: true, partner: true, reports: $reports), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
                        'computed_at' => $now,
                    ]);
                    $written++;
                }
            }
        });

        return $written;
    }

    /** @return array{data: list<array<string, mixed>>, years: list<int>, year: int, snapshot_at: ?string} */
    public function read(string $groupBy, ?int $year): array
    {
        $years = DB::table('growth_snapshots')->where('group_by', $groupBy)->orderBy('fiscal_year')->pluck('fiscal_year')->map(fn ($y) => (int) $y)->all();
        $year ??= $years === [] ? (int) now()->year - 1 : (int) end($years);
        $row = DB::table('growth_snapshots')->where('group_by', $groupBy)->where('fiscal_year', $year)->first();

        return [
            'data' => $row === null ? [] : (array) json_decode((string) $row->payload, true, 512, JSON_THROW_ON_ERROR),
            'years' => $years,
            'year' => $year,
            'snapshot_at' => $row === null ? null : (string) $row->computed_at,
        ];
    }
}
