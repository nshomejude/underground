<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

use Application\Accounting\Services\FinanceAudit;
use Application\Accounting\Services\FinanceGate;
use Application\Accounting\Services\Ledger;
use DateTimeImmutable;
use Domain\Accounting\Entries\EntryDraft;
use Domain\Accounting\Entries\EntryLine;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Str;
use Throwable;

final class PostManualEntryHandler
{
    public function __construct(private readonly Ledger $ledger, private readonly FinanceAudit $audit) {}

    public function __invoke(PostManualEntry $command): int
    {
        FinanceGate::authorize($command->actorId);

        try {
            $date = new DateTimeImmutable($command->date);
        } catch (Throwable) {
            throw RuleViolation::invalid('The date is not valid.', 'date');
        }

        $lines = [];
        foreach ($command->lines as $line) {
            $code = (string) ($line['account_code'] ?? '');
            $debit = (int) ($line['debit_minor'] ?? 0);
            $credit = (int) ($line['credit_minor'] ?? 0);
            $project = isset($line['project_id']) && $line['project_id'] !== '' ? (int) $line['project_id'] : null;
            $member = isset($line['member_id']) && $line['member_id'] !== '' ? (int) $line['member_id'] : null;
            $memo = isset($line['memo']) && $line['memo'] !== '' ? (string) $line['memo'] : null;

            $lines[] = $debit > 0 && $credit === 0
                ? EntryLine::debit($code, $debit, $project, $member, $memo, true)
                : EntryLine::credit($code, $credit, $project, $member, $memo, true);
        }

        $entryId = $this->ledger->post(new EntryDraft(
            $command->journal, $date, $command->description, $lines, strtoupper($command->currency),
            'manual', (string) Str::uuid(), $command->reference,
        ), null, $command->actorId);

        $this->audit->record('entry.posted', 'journal_entry', $entryId, ['journal' => $command->journal]);

        return $entryId;
    }
}
