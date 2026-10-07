<?php

declare(strict_types=1);

namespace Application\Accounting\Services;

use Domain\Accounting\Chart\AccountMap;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finance reports over the active chart's postings. Each returns the same shape so
 * pages, CSV streams and the API share it:
 *   ['report' => string, 'title' => string, 'params' => array, 'columns' => array<key, label>,
 *    'rows' => list<array>, 'totals' => array]
 * Amounts are integer minor units. Accounts follow OHADA classes: 6 charges,
 * 7 produits, 8 HAO; balance-sheet classes 1-5 are classified by balance sign.
 */
final class LedgerReports
{
    public const REPORTS = [
        'trial-balance' => 'Balance générale',
        'general-ledger' => 'Grand livre',
        'income-statement' => 'Compte de résultat',
        'balance-sheet' => 'Bilan',
        'cash-position' => 'Position de trésorerie',
        'projects' => 'Fonds affectés par projet',
        'budget-vs-actual' => 'Budget / réalisé',
    ];

    /** @param array<string, mixed> $params */
    public function run(string $report, array $params): array
    {
        $from = $this->date($params['from'] ?? null, 'from') ?? now()->startOfYear()->format('Y-m-d');
        $to = $this->date($params['to'] ?? null, 'to') ?? now()->format('Y-m-d');

        return match ($report) {
            'trial-balance' => $this->trialBalance($from, $to),
            'general-ledger' => $this->generalLedger((string) ($params['account'] ?? ''), $from, $to),
            'income-statement' => $this->incomeStatement($from, $to),
            'balance-sheet' => $this->balanceSheet($to),
            'cash-position' => $this->cashPosition($to),
            'projects' => $this->projects($from, $to),
            'budget-vs-actual' => $this->budgetVsActual((int) ($params['year'] ?? substr($to, 0, 4))),
            default => throw RuleViolation::notFound('No such report.'),
        };
    }

    public function trialBalance(string $from, string $to): array
    {
        $rows = $this->balances($this->lines()->whereBetween('l.entry_date', [$from, $to]))
            ->map(static function (object $r): array {
                $net = (int) $r->debit - (int) $r->credit;

                return [
                    'code' => (string) $r->code, 'name' => (string) $r->name,
                    'debit_minor' => (int) $r->debit, 'credit_minor' => (int) $r->credit,
                    'balance_debit_minor' => max($net, 0), 'balance_credit_minor' => max(-$net, 0),
                ];
            })->all();

        return $this->shape('trial-balance', compact('from', 'to'), [
            'code' => 'Compte', 'name' => 'Intitulé', 'debit_minor' => 'Débit', 'credit_minor' => 'Crédit',
            'balance_debit_minor' => 'Solde débiteur', 'balance_credit_minor' => 'Solde créditeur',
        ], $rows, $this->sum($rows, ['debit_minor', 'credit_minor', 'balance_debit_minor', 'balance_credit_minor']));
    }

    public function generalLedger(string $account, string $from, string $to): array
    {
        $account = trim($account);
        if (! preg_match('/^\d{1,20}$/', $account)) {
            throw RuleViolation::invalid('Choose an account code.', 'account');
        }

        $scope = fn (): Builder => $this->lines()->where(fn (Builder $q) => $q->where('l.account_code', $account)->orWhere('l.account_code', 'like', $account.'%'));

        $opening = (clone $scope())->where('l.entry_date', '<', $from)->selectRaw('COALESCE(SUM(l.debit_minor),0) - COALESCE(SUM(l.credit_minor),0) as net')->value('net');
        $running = (int) $opening;

        $rows = [['date' => $from, 'number' => '', 'journal' => '', 'account' => $account, 'description' => 'Solde à nouveau', 'debit_minor' => 0, 'credit_minor' => 0, 'balance_minor' => $running]];

        foreach ($scope()->whereBetween('l.entry_date', [$from, $to])->orderBy('l.entry_date')->orderBy('l.id')
            ->get(['l.entry_date', 'e.number', 'e.journal_code', 'l.account_code', 'e.description', 'l.memo', 'l.debit_minor', 'l.credit_minor']) as $r) {
            $running += (int) $r->debit_minor - (int) $r->credit_minor;
            $rows[] = [
                'date' => substr((string) $r->entry_date, 0, 10), 'number' => $r->number, 'journal' => $r->journal_code,
                'account' => $r->account_code, 'description' => $r->memo ?: $r->description,
                'debit_minor' => (int) $r->debit_minor, 'credit_minor' => (int) $r->credit_minor, 'balance_minor' => $running,
            ];
        }

        $totals = $this->sum(array_slice($rows, 1), ['debit_minor', 'credit_minor']) + ['opening_minor' => (int) $opening, 'closing_minor' => $running];

        return $this->shape('general-ledger', compact('account', 'from', 'to'), [
            'date' => 'Date', 'number' => 'Pièce', 'journal' => 'Journal', 'account' => 'Compte', 'description' => 'Libellé',
            'debit_minor' => 'Débit', 'credit_minor' => 'Crédit', 'balance_minor' => 'Solde',
        ], $rows, $totals);
    }

    public function incomeStatement(string $from, string $to): array
    {
        $rows = $this->balances($this->lines()->whereBetween('l.entry_date', [$from, $to])->whereIn('a.class', [6, 7, 8]))
            ->map(static fn (object $r): array => [
                'code' => (string) $r->code, 'name' => (string) $r->name,
                'section' => str_starts_with((string) $r->code, '7') ? 'produits' : (str_starts_with((string) $r->code, '6') ? 'charges' : 'hao'),
                'amount_minor' => str_starts_with((string) $r->code, '6') ? (int) $r->debit - (int) $r->credit : (int) $r->credit - (int) $r->debit,
            ])->all();

        $revenue = array_sum(array_map(static fn ($r) => $r['section'] === 'produits' ? $r['amount_minor'] : 0, $rows));
        $expenses = array_sum(array_map(static fn ($r) => $r['section'] === 'charges' ? $r['amount_minor'] : 0, $rows));
        $hao = array_sum(array_map(static fn ($r) => $r['section'] === 'hao' ? $r['amount_minor'] : 0, $rows));

        return $this->shape('income-statement', compact('from', 'to'), [
            'section' => 'Rubrique', 'code' => 'Compte', 'name' => 'Intitulé', 'amount_minor' => 'Montant',
        ], $rows, ['revenue_minor' => $revenue, 'expenses_minor' => $expenses, 'hao_minor' => $hao, 'result_minor' => $revenue - $expenses + $hao]);
    }

    public function balanceSheet(string $asOf): array
    {
        $balances = $this->balances($this->lines()->where('l.entry_date', '<=', $asOf));
        $rows = [];
        $result = 0;

        foreach ($balances as $r) {
            $code = (string) $r->code;
            $net = (int) $r->debit - (int) $r->credit;

            if (in_array($code[0], ['6', '7', '8'], true)) {
                $result -= $net; // produits (credit) increase the result

                continue;
            }
            if ($net === 0) {
                continue;
            }

            $isAsset = $code[0] === '1' ? false : ($code[0] === '2' || $code[0] === '3' || $net > 0);
            $rows[] = [
                'side' => $isAsset ? 'actif' : 'passif', 'code' => $code, 'name' => (string) $r->name,
                'amount_minor' => $isAsset ? $net : -$net,
            ];
        }

        $rows[] = ['side' => 'passif', 'code' => '', 'name' => 'Résultat de la période (non affecté)', 'amount_minor' => $result];

        $assets = array_sum(array_map(static fn ($r) => $r['side'] === 'actif' ? $r['amount_minor'] : 0, $rows));
        $liabilities = array_sum(array_map(static fn ($r) => $r['side'] === 'passif' ? $r['amount_minor'] : 0, $rows));

        return $this->shape('balance-sheet', ['to' => $asOf], [
            'side' => 'Côté', 'code' => 'Compte', 'name' => 'Intitulé', 'amount_minor' => 'Montant',
        ], $rows, ['assets_minor' => $assets, 'liabilities_minor' => $liabilities, 'result_minor' => $result]);
    }

    public function cashPosition(string $asOf): array
    {
        $rows = $this->balances($this->lines()->where('l.entry_date', '<=', $asOf)->where('a.class', 5))
            ->map(static fn (object $r): array => ['code' => (string) $r->code, 'name' => (string) $r->name, 'balance_minor' => (int) $r->debit - (int) $r->credit])
            ->all();

        return $this->shape('cash-position', ['to' => $asOf], ['code' => 'Compte', 'name' => 'Intitulé', 'balance_minor' => 'Solde'],
            $rows, $this->sum($rows, ['balance_minor']));
    }

    public function projects(string $from, string $to): array
    {
        $map = AccountMap::fromConfig();
        $restricted = $map->code('project_restricted_funds');
        $expenses = $map->code('project_expenses');

        $rows = $this->lines()->whereNotNull('l.project_id')->where('l.entry_date', '<=', $to)
            ->groupBy('l.project_id')->orderBy('l.project_id')
            ->selectRaw('l.project_id,
                COALESCE(SUM(CASE WHEN l.account_code = ? AND l.entry_date >= ? THEN l.credit_minor ELSE 0 END),0) as received,
                COALESCE(SUM(CASE WHEN l.account_code = ? AND l.entry_date >= ? THEN l.debit_minor - l.credit_minor ELSE 0 END),0) as spent,
                COALESCE(SUM(CASE WHEN l.account_code = ? THEN l.credit_minor - l.debit_minor ELSE 0 END),0) as available',
                [$restricted, $from, $expenses, $from, $restricted])
            ->get()
            ->map(static fn (object $r): array => [
                'project_id' => (int) $r->project_id, 'received_minor' => (int) $r->received,
                'spent_minor' => (int) $r->spent, 'available_minor' => (int) $r->available,
            ])->all();

        return $this->shape('projects', compact('from', 'to'), [
            'project_id' => 'Projet', 'received_minor' => 'Contributions reçues', 'spent_minor' => 'Dépenses',
            'available_minor' => 'Fonds affectés disponibles',
        ], $rows, $this->sum($rows, ['received_minor', 'spent_minor', 'available_minor']));
    }

    public function budgetVsActual(int $year): array
    {
        $rows = [];

        foreach (DB::table('ledger_budgets')->where('fiscal_year', $year)->orderBy('account_code')->orderBy('project_id')->get() as $b) {
            $q = $this->lines()->whereBetween('l.entry_date', [sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)]);
            if ($b->account_code !== null) {
                $q->where('l.account_code', 'like', $b->account_code.'%');
            }
            if ($b->project_id !== null) {
                $q->where('l.project_id', $b->project_id);
            }

            $sums = $q->selectRaw('COALESCE(SUM(l.debit_minor),0) as d, COALESCE(SUM(l.credit_minor),0) as c')->first();
            $actual = $b->account_code !== null && str_starts_with((string) $b->account_code, '7') ? (int) $sums->c - (int) $sums->d : (int) $sums->d - (int) $sums->c;

            $rows[] = [
                'label' => (string) $b->label, 'account_code' => $b->account_code, 'project_id' => $b->project_id === null ? null : (int) $b->project_id,
                'budget_minor' => (int) $b->amount_minor, 'actual_minor' => $actual, 'variance_minor' => (int) $b->amount_minor - $actual,
                'consumed_pct' => (int) $b->amount_minor === 0 ? null : round($actual * 100 / (int) $b->amount_minor, 1),
            ];
        }

        return $this->shape('budget-vs-actual', ['year' => $year], [
            'label' => 'Budget', 'account_code' => 'Compte', 'project_id' => 'Projet', 'budget_minor' => 'Budget',
            'actual_minor' => 'Réalisé', 'variance_minor' => 'Écart', 'consumed_pct' => '% consommé',
        ], $rows, $this->sum($rows, ['budget_minor', 'actual_minor', 'variance_minor']));
    }

    /** Lines of the active chart joined to their entry and account. */
    public function lines(): Builder
    {
        return DB::table('ledger_lines as l')
            ->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->join('ledger_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('e.chart', AccountMap::fromConfig()->chart);
    }

    private function balances(Builder $lines): Collection
    {
        return $lines->groupBy('a.code', 'a.name')->orderBy('a.code')
            ->selectRaw('a.code as code, a.name as name, COALESCE(SUM(l.debit_minor),0) as debit, COALESCE(SUM(l.credit_minor),0) as credit')
            ->get();
    }

    private function date(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            throw RuleViolation::invalid('Dates use the YYYY-MM-DD format.', $field);
        }

        return $value;
    }

    /** @param list<array<string, mixed>> $rows @param list<string> $keys */
    private function sum(array $rows, array $keys): array
    {
        $totals = [];
        foreach ($keys as $key) {
            $totals[$key] = array_sum(array_map(static fn (array $r): int => (int) ($r[$key] ?? 0), $rows));
        }

        return $totals;
    }

    private function shape(string $report, array $params, array $columns, array $rows, array $totals): array
    {
        return ['report' => $report, 'title' => self::REPORTS[$report], 'params' => $params, 'columns' => $columns, 'rows' => array_values($rows), 'totals' => $totals];
    }
}
