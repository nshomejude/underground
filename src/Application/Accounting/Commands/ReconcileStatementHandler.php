<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

use Application\Accounting\Services\FinanceAudit;
use Application\Accounting\Services\FinanceGate;
use Application\Accounting\Services\Reconciler;

final class ReconcileStatementHandler
{
    public function __construct(private readonly Reconciler $reconciler, private readonly FinanceAudit $audit) {}

    public function __invoke(ReconcileStatement $command): int
    {
        FinanceGate::authorize($command->actorId);

        if ($command->statementLineId !== null && $command->ledgerLineId !== null) {
            $this->reconciler->matchManually($command->statementLineId, $command->ledgerLineId);
            $this->audit->record('statement.matched', 'statement_line', $command->statementLineId, ['ledger_line_id' => $command->ledgerLineId]);

            return 1;
        }

        $matched = $this->reconciler->autoMatch($command->source);
        $this->audit->record('statement.auto_matched', 'statement', $command->source, ['matched' => $matched]);

        return $matched;
    }
}
