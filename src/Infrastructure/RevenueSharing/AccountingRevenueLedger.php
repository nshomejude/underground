<?php

declare(strict_types=1);

namespace Infrastructure\RevenueSharing;

use Application\Accounting\Services\Ledger;
use DateTimeImmutable;
use Domain\Accounting\Chart\AccountMap;
use Domain\Accounting\Entries\EntryDraft;
use Domain\Accounting\Entries\EntryLine;
use Domain\RevenueSharing\RevenueLedger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Adapter to the Accounting context's ledger service (erp-10). This context's
 * accounts (opesware_payable, operator_revenue_share) are resolved per chart
 * from config revenue_share.accounts and posted as raw codes, so accounting.map
 * stays untouched; cash accounts (bank, mtn_clearing, ...) use accounting.map.
 * Idempotent per source.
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

        $contra = $this->code('operator_revenue_share');
        $lines = [];
        foreach ($payables as $account => $amount) {
            $payable = $this->code($account);
            $lines[] = $amount > 0
                ? EntryLine::debit($contra, $amount, memberId: $memberId, isCode: true)
                : EntryLine::credit($contra, -$amount, memberId: $memberId, isCode: true);
            $lines[] = $amount > 0
                ? EntryLine::credit($payable, $amount, memberId: $memberId, isCode: true)
                : EntryLine::debit($payable, -$amount, memberId: $memberId, isCode: true);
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
            [EntryLine::debit($this->code($payableAccount), $amount, isCode: true), EntryLine::credit((string) $target['account'], $amount)],
            $currency, self::SETTLEMENT_SOURCE, (string) $settlementId, mb_substr($reference, 0, 100),
        ), null, $actorId);
    }

    /** Code of one of this context's logical accounts in the active chart (config revenue_share.accounts). */
    private function code(string $logical): string
    {
        $chart = AccountMap::fromConfig()->chart;

        return (string) (config("revenue_share.accounts.{$chart}.{$logical}.0")
            ?? throw new InvalidArgumentException("No account is mapped for '{$logical}' in chart {$chart} (config/revenue_share.php)."));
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
