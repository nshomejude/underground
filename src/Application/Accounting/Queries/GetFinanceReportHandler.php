<?php

declare(strict_types=1);

namespace Application\Accounting\Queries;

use Application\Accounting\Services\FinanceGate;
use Application\Accounting\Services\LedgerReports;

final class GetFinanceReportHandler
{
    public function __construct(private readonly LedgerReports $reports) {}

    /** @return array<string, mixed> */
    public function __invoke(GetFinanceReport $query): array
    {
        FinanceGate::authorize($query->actorId);

        return $this->reports->run($query->report, $query->params);
    }
}
