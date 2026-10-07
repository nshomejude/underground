<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Http\Web;

use Application\Investment\Commands\ReviewFinancialReport;
use Application\Investment\Queries\AdminListFinancials;
use Application\Investment\Queries\CompanyGrowth;
use Application\Investment\Support\FinancialInput;
use Domain\Investment\ValueObjects\ReportStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Infrastructure\Companies\CompanyDocumentVault;
use Infrastructure\Companies\Http\Web\DispatchesCompanyCommands;
use Infrastructure\Investment\Models\FinancialReport;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** /admin/financials: submissions queue, acknowledge/query, growth dashboards (SVG) and CSV export. */
final class AdminFinancialsController extends Controller
{
    use DispatchesCompanyCommands;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    protected function bus(): CommandBus
    {
        return $this->commands;
    }

    /** @return array{year: ?int, status: ?string, group_by: string} */
    private function filters(Request $request): array
    {
        $input = $request->validate([
            'year' => ['sometimes', 'nullable', 'integer', 'min:1990', 'max:2100'],
            'status' => ['sometimes', 'nullable', Rule::in(ReportStatus::values())],
            'group_by' => ['sometimes', Rule::in(['sector', 'region', 'size_band', 'company'])],
        ]);

        return ['year' => isset($input['year']) ? (int) $input['year'] : null, 'status' => $input['status'] ?? null, 'group_by' => $input['group_by'] ?? 'sector'];
    }

    public function index(Request $request): View
    {
        $f = $this->filters($request);
        $growth = $this->queries->ask(new CompanyGrowth($request->user()->id, $f['group_by'], $f['year'], suppress: false));

        $chart = $f['group_by'] === 'company'
            ? SvgChart::bars(array_column(array_map(fn ($c) => ['k' => (string) $c['name'], 'v' => $c['cagr_pct']], $growth['data']), 'v', 'k'), 'Revenue CAGR % by company')
            : SvgChart::bars(array_column(array_map(fn ($b) => ['k' => $b['bucket'], 'v' => $b['revenue_total_minor'] ?? null], $growth['data']), 'v', 'k'), 'Total revenue by '.$f['group_by']);

        return view('investment.admin.financials', [
            'filters' => $f,
            'reports' => $this->queries->ask(new AdminListFinancials($request->user()->id, $f['year'], $f['status'])),
            'growth' => $growth,
            'chart' => $chart,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $f = $this->filters($request);
        $rows = $this->queries->ask(new AdminListFinancials($request->user()->id, $f['year'], $f['status']));
        $columns = ['company_id', 'company_name', 'region', 'size_band', 'fiscal_year', 'currency', 'status', 'revision', ...array_keys(FinancialInput::LABELS), 'submitted_at'];

        return response()->streamDownload(function () use ($rows, $columns): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, $columns, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($c) => self::cell($row[$c] ?? null), $columns), escape: '');
            }
            fclose($out);
        }, 'company-financials-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function review(Request $request, int $report): RedirectResponse
    {
        $input = $request->validate(['acknowledge' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:2000']]);

        return $this->run(new ReviewFinancialReport($report, $request->user()->id, $request->boolean('acknowledge'), $input['note'] ?? null), 'Review saved.');
    }

    public function attachment(Request $request, int $report, CompanyDocumentVault $vault): StreamedResponse
    {
        $model = FinancialReport::query()->whereKey($report)->where('status', '!=', 'draft')->first();
        if ($model?->attachment_path === null) {
            throw RuleViolation::notFound('No attachment.');
        }

        return $vault->disk()->download($model->attachment_path, (string) $model->attachment_name, ['Cache-Control' => 'private, no-store']);
    }

    /** Neutralises spreadsheet formula injection. */
    private static function cell(mixed $value): string
    {
        $s = (string) ($value ?? '');

        return $s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($s) ? "'".$s : $s;
    }
}
