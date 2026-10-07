<?php

declare(strict_types=1);

namespace Application\Accounting\Services;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gap-free counters. The counter row is locked FOR UPDATE inside the caller's
 * transaction, so a number is only consumed if the posting commits, and two
 * concurrent postings serialize on the row.
 */
final class Sequences
{
    public function next(string $name, int $year): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Sequences::next() must run inside a transaction.');
        }

        DB::table('ledger_sequences')->insertOrIgnore(['name' => $name, 'year' => $year, 'last_value' => 0]);

        $row = DB::table('ledger_sequences')->where('name', $name)->where('year', $year)->lockForUpdate()->first();
        $next = (int) $row->last_value + 1;

        DB::table('ledger_sequences')->where('name', $name)->where('year', $year)->update(['last_value' => $next]);

        return $next;
    }
}
