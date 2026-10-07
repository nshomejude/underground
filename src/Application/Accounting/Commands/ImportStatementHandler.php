<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

use Application\Accounting\Services\FinanceAudit;
use Application\Accounting\Services\FinanceGate;
use Application\Accounting\Services\Reconciler;
use DateTimeImmutable;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ImportStatementHandler
{
    private const MAX_LINES = 10_000;

    public function __construct(private readonly Reconciler $reconciler, private readonly FinanceAudit $audit) {}

    /** @return array{imported: int, skipped: int, matched: int} */
    public function __invoke(ImportStatement $command): array
    {
        FinanceGate::authorize($command->actorId);
        $this->reconciler->accountCodeFor($command->source); // validates the source

        $rows = array_values(array_filter(
            array_map(static fn (string $l): array => str_getcsv($l, ',', '"', ''), preg_split('/\r\n|\n|\r/', trim($command->csv)) ?: []),
            static fn (array $r): bool => $r !== [null] && $r !== [''],
        ));

        $header = array_map(static fn ($h): string => strtolower(trim((string) $h)), array_shift($rows) ?? []);
        foreach (['date', 'reference', 'amount'] as $required) {
            if (! in_array($required, $header, true)) {
                throw RuleViolation::invalid("The statement needs a '{$required}' column.", 'file');
            }
        }
        if (count($rows) > self::MAX_LINES) {
            throw RuleViolation::invalid('The statement has too many lines (max '.self::MAX_LINES.').', 'file');
        }

        $imported = 0;
        $skipped = 0;

        foreach ($rows as $i => $row) {
            $data = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), null));
            $line = $i + 2;

            try {
                $date = new DateTimeImmutable(trim((string) $data['date']));
            } catch (Throwable) {
                throw RuleViolation::invalid("Line {$line}: invalid date.", 'file');
            }
            $amount = trim(str_replace([' ', "\u{a0}"], '', (string) $data['amount']));
            if (! preg_match('/^-?\d+$/', $amount)) {
                throw RuleViolation::invalid("Line {$line}: the amount must be a whole number of minor units.", 'file');
            }
            $reference = trim((string) $data['reference']);
            if ($reference === '' || mb_strlen($reference) > 120) {
                throw RuleViolation::invalid("Line {$line}: a reference (max 120 characters) is required.", 'file');
            }
            $currency = strtoupper(trim((string) ($data['currency'] ?? '')) ?: (string) config('accounting.currency', 'XAF'));

            $inserted = DB::table('ledger_statement_lines')->insertOrIgnore([
                'source' => $command->source,
                'external_ref' => $reference,
                'txn_date' => $date->format('Y-m-d'),
                'amount_minor' => (int) $amount,
                'currency' => substr($currency, 0, 3),
                'description' => mb_substr((string) ($data['description'] ?? ''), 0, 500),
                'imported_by' => $command->actorId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $inserted === 1 ? $imported++ : $skipped++;
        }

        $matched = $this->reconciler->autoMatch($command->source);
        $this->audit->record('statement.imported', 'statement', $command->source, compact('imported', 'skipped', 'matched'));

        return ['imported' => $imported, 'skipped' => $skipped, 'matched' => $matched];
    }
}
