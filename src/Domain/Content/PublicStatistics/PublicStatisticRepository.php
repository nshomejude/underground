<?php

declare(strict_types=1);

namespace Domain\Content\PublicStatistics;

/** Stored settings of the public figures and their live sources. */
interface PublicStatisticRepository
{
    /** @return array<string, array{mode: string, value: ?string, as_of: ?string}> keyed by statistic key */
    public function settings(): array;

    public function save(string $key, string $mode, ?string $value, ?string $asOf): void;

    /** The live count for a key with a live source (null when it cannot be computed). */
    public function liveCount(string $key): ?int;
}
