<?php

declare(strict_types=1);

namespace Infrastructure\RevenueSharing;

use Application\Accounting\Services\Ledger;
use DateTimeImmutable;
use Domain\Accounting\Entries\EntryDraft;
use Domain\Accounting\Entries\EntryLine;
use Domain\RevenueSharing\RevenueLedger;
use Illuminate\Support\Facades\DB;

/**
 * Adapter to the Accounting context's ledger service (erp-10). Posts on logical
 * accounts mapped per chart (config revenue_share.accounts, merged into
 * accounting.map by RevenueSharingServiceProvider). Idempotent per source.
 */
final class AccountingRevenueLedger implements RevenueLedger
{
    public const ALLOCATION_SOURCE = 'revenue_share.allocation.recorded.v1';

    public const SETTLEMENT_SOURCE = 'revenue_share.settlement.recorded.v1';

    public function __construct(private readonly Ledger $ledger) {}

    public function postAllocation(string $sourceId, array $payables, string $currency, DateTimeImmutable $date, string $description, ?int $memberId): ?int
    {
        $payables = array_filter($payables, static fn (int $amount): bool => $amount !== 0);
        if ($payables === [] || ! config('revenue_share.post_to_ledger', true)) {
            return null;
        }
        if ($existing = $this->existing(self::ALLOCATION_SOURCE, $sourceId)) {
            return $existing;
        }

        $lines = [];
        foreach ($payables as $account => $amount) {
            $lines[] = $amount > 0
                ? EntryLine::debit('operator_revenue_share', $amount, memberId: $memberId)
                : EntryLine::credit('operator_revenue_share', -$amount, memberId: $memberId);
            $lines[] = $amount > 0
                ? EntryLine::credit($account, $amount, memberId: $memberId)
                : EntryLine::debit($account, -$amount, memberId: $memberId);
        }

        return $this->ledger->post(new EntryDraft(
            'OD', $this->open($date), mb_substr($description, 0, 400), $lines, $currency, self::ALLOCATION_SOURCE, $sourceId,
        ));
    }

    public function postSettlement(int $settlementId, string $payableAccount, int $amount, string $currency, string $method, DateTimeImmutable $date, string $reference, ?int $actorId): ?int
    {
        if ($amount <= 0 || ! config('revenue_share.post_to_ledger', true)) {
            return null;
        }
        if ($existing = $this->existing(self::SETTLEMENT_SOURCE, (string) $settlementId)) {
            return $existing;
        }

        $target = (array) config("revenue_share.settlement_methods.{$method}", ['account' => 'bank', 'journal' => 'BQ']);

        return $this->ledger->post(new EntryDraft(
            (string) $target['journal'], $this->open($date), 'Reversement quote-part opérateur - '.$reference,
            [EntryLine::debit($payableAccount, $amount), EntryLine::credit((string) $target['account'], $amount)],
            $currency, self::SETTLEMENT_SOURCE, (string) $settlementId, mb_substr($reference, 0, 100),
        ), null, $actorId);
    }

    private function existing(string $type, string $id): ?int
    {
        $found = DB::table('ledger_entries')->where('source_type', $type)->where('source_id', $id)->value('id');

        return $found === null ? null : (int) $found;
    }

    /** A date in a closed period is booked today (closed books never change). */
    private function open(DateTimeImmutable $date): DateTimeImmutable
    {
        return $this->ledger->isOpen($date) ? $date : now()->startOfDay()->toDateTimeImmutable();
    }
}
