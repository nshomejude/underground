<?php

declare(strict_types=1);

namespace Application\Accounting\Services;

use Generator;
use Shared\Csv\CsvCell;

/**
 * Flat journal export for the external accountant, in a layout Sage 100
 * Comptabilité ("Import paramétrable") and Sage SAARI import directly; see
 * docs/accounting/README.md for the column spec and the matching Sage format file.
 *
 * Separator ';', no thousands separator, dates JJMMAA, amounts in currency units
 * (XAF has no minor unit; other currencies are divided by 10^decimals).
 */
final class SageExport
{
    public const HEADER = ['Code journal', 'Date', 'N° pièce', 'N° compte général', 'Libellé écriture', 'Débit', 'Crédit', 'Référence', 'Section analytique', 'Devise'];

    private const DECIMALS = ['XAF' => 0, 'XOF' => 0, 'EUR' => 2, 'USD' => 2];

    public function __construct(private readonly LedgerReports $reports) {}

    /** @return Generator<int, list<string>> */
    public function rows(string $from, string $to): Generator
    {
        yield self::HEADER;

        $lines = $this->reports->lines()->whereBetween('l.entry_date', [$from, $to])
            ->orderBy('e.entry_date')->orderBy('e.id')->orderBy('l.id')
            ->select(['e.journal_code', 'l.entry_date', 'e.number', 'l.account_code', 'e.description', 'l.memo', 'l.debit_minor', 'l.credit_minor', 'e.reference', 'l.project_id', 'l.currency']);

        foreach ($lines->lazy(500) as $l) {
            $decimals = self::DECIMALS[$l->currency] ?? 2;
            $date = (string) $l->entry_date;

            yield [
                (string) $l->journal_code,
                substr($date, 8, 2).substr($date, 5, 2).substr($date, 2, 2),
                (string) $l->number,
                (string) $l->account_code,
                self::clean((string) ($l->memo ?: $l->description), 69),
                self::amount((int) $l->debit_minor, $decimals),
                self::amount((int) $l->credit_minor, $decimals),
                self::clean((string) ($l->reference ?? ''), 17),
                $l->project_id === null ? '' : 'PRJ'.$l->project_id,
                (string) $l->currency,
            ];
        }
    }

    private static function amount(int $minor, int $decimals): string
    {
        if ($minor === 0) {
            return '';
        }

        return $decimals === 0 ? (string) $minor : intdiv($minor, 10 ** $decimals).','.str_pad((string) ($minor % (10 ** $decimals)), $decimals, '0', STR_PAD_LEFT);
    }

    /**
     * Strips separators/newlines and CSV-injection leaders, truncates to Sage's field length.
     * Valid numbers (e.g. a "-500" reference) are kept as they are.
     */
    private static function clean(string $value, int $max): string
    {
        $value = trim(str_replace([';', "\r", "\n", "\t"], ' ', $value));
        while (CsvCell::isDangerous($value)) {
            $value = ltrim(substr($value, 1));
        }

        return mb_substr($value, 0, $max);
    }
}
