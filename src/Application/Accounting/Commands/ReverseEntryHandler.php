<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

use Application\Accounting\Services\FinanceAudit;
use Application\Accounting\Services\FinanceGate;
use Application\Accounting\Services\Ledger;
use Domain\Shared\Exceptions\RuleViolation;

final class ReverseEntryHandler
{
    public function __construct(private readonly Ledger $ledger, private readonly FinanceAudit $audit) {}

    public function __invoke(ReverseEntry $command): int
    {
        FinanceGate::authorize($command->actorId);

        if (trim($command->reason) === '') {
            throw RuleViolation::invalid('A reason is required.', 'reason');
        }

        $id = $this->ledger->reverse($command->entryId, $command->actorId, $command->reason);
        $this->audit->record('entry.reversed', 'journal_entry', $command->entryId, ['reversal_id' => $id, 'reason' => $command->reason]);

        return $id;
    }
}
