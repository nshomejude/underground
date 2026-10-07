<?php

declare(strict_types=1);

namespace Application\Accounting\Services;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Invoices (FAC-YYYY-NNNNNN) and receipts (REC-YYYY-NNNNNN), numbered gap-free
 * per kind and year. One document per (kind, source): issuing twice is a no-op.
 * PDF rendering is optional (only when dompdf is installed, see DocumentPdf).
 */
final class Documents
{
    private const PREFIX = ['invoice' => 'FAC', 'receipt' => 'REC'];

    public function __construct(private readonly Sequences $sequences) {}

    public function issue(string $kind, string $sourceType, string $sourceId, ?int $entryId, ?int $memberId, int $amountMinor, string $currency, string $description, DateTimeImmutable $issuedAt): int
    {
        return DB::transaction(function () use ($kind, $sourceType, $sourceId, $entryId, $memberId, $amountMinor, $currency, $description, $issuedAt): int {
            $existing = DB::table('ledger_documents')->where('kind', $kind)->where('source_type', $sourceType)->where('source_id', $sourceId)->value('id');
            if ($existing !== null) {
                return (int) $existing;
            }

            $year = (int) $issuedAt->format('Y');
            $sequence = $this->sequences->next('document:'.$kind, $year);

            return (int) DB::table('ledger_documents')->insertGetId([
                'kind' => $kind,
                'number' => sprintf('%s-%d-%06d', self::PREFIX[$kind], $year, $sequence),
                'year' => $year,
                'sequence' => $sequence,
                'entry_id' => $entryId,
                'member_id' => $memberId,
                'amount_minor' => $amountMinor,
                'currency' => $currency,
                'description' => mb_substr($description, 0, 500),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'issued_at' => $issuedAt->format('Y-m-d H:i:s'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
