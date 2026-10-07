<?php

declare(strict_types=1);

namespace Application\Accounting\Queries;

use Application\Accounting\Services\LedgerReports;

/**
 * One of LedgerReports::REPORTS. Params: from, to (YYYY-MM-DD), account (general-ledger), year (budget-vs-actual).
 *
 * @see LedgerReports
 */
final readonly class GetFinanceReport
{
    /** @param array<string, mixed> $params */
    public function __construct(public ?int $actorId, public string $report, public array $params = []) {}
}
