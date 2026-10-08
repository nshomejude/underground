<?php

declare(strict_types=1);

namespace Interfaces\Http\Accounting;

use Application\Accounting\Commands\ClosePeriod;
use Application\Accounting\Commands\ImportStatement;
use Application\Accounting\Commands\PostManualEntry;
use Application\Accounting\Commands\ReconcileStatement;
use Application\Accounting\Commands\ReverseEntry;
use Application\Accounting\Commands\SaveAccount;
use Application\Accounting\Commands\SetBudget;
use Application\Accounting\Queries\GetEntry;
use Application\Accounting\Queries\GetFinanceReport;
use Application\Accounting\Queries\ListLedger;
use Application\Accounting\Services\FinanceGate;
use Application\Accounting\Services\LedgerReports;
use Application\Accounting\Services\SageExport;
use Domain\Accounting\Chart\AccountMap;
use Domain\Shared\Exceptions\RuleViolation;
use Dompdf\Dompdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\Response;

/** /admin/finance/*: the same commands and queries as /api/v1/accounting, as Blade pages. */
final class FinanceController extends Controller
{
    public function __construct(private readonly CommandBus $commands, private readonly QueryBus $queries) {}

    public function dashboard(Request $request): View
    {
        $id = $request->user()->id;

        return view('admin.finance.dashboard', [
            'chart' => AccountMap::fromConfig()->chart,
            'cash' => $this->queries->ask(new GetFinanceReport($id, 'cash-position')),
            'income' => $this->queries->ask(new GetFinanceReport($id, 'income-statement')),
            'reports' => LedgerReports::REPORTS,
            'unmatched' => DB::table('ledger_statement_lines')->whereNull('matched_line_id')->count(),
        ]);
    }

    public function index(Request $request, string $resource): View
    {
        $filters = $request->only(['journal', 'kind', 'source', 'unmatched', 'year']);
        $page = $this->guard(fn () => $this->queries->ask(new ListLedger($request->user()->id, $resource, $filters, $request->query('cursor') ? (string) $request->query('cursor') : null, 50)), 'cursor');

        return view('admin.finance.index', [
            'resource' => $resource,
            'page' => $page,
            'filters' => $filters,
            'journals' => (array) config('accounting.journals'),
            'sources' => array_keys((array) config('accounting.statement_sources')),
            'chart' => AccountMap::fromConfig()->chart,
        ]);
    }

    public function showEntry(Request $request, int $id): View
    {
        return view('admin.finance.entry', ['entry' => $this->guard(fn () => $this->queries->ask(new GetEntry($request->user()->id, $id)))]);
    }

    public function createEntry(Request $request): View
    {
        FinanceGate::authorize($request->user()->id);

        return view('admin.finance.entry-create', [
            'journals' => (array) config('accounting.journals'),
            'accounts' => DB::table('ledger_accounts')->where('chart', AccountMap::fromConfig()->chart)->where('is_active', true)
                ->whereRaw('LENGTH(code) > 2')->orderBy('code')->get(['code', 'name']),
        ]);
    }

    public function storeEntry(Request $request): RedirectResponse
    {
        $v = EntryInput::validate($request);
        $id = $this->guard(fn () => $this->commands->dispatch(new PostManualEntry(
            $request->user()->id, $v['journal'], $v['date'], $v['description'], $v['lines'], strtoupper($v['currency'] ?? 'XAF'), $v['reference'] ?? null,
        )));

        return redirect()->route('admin.finance.entries.show', $id)->with('status', 'Écriture comptabilisée.');
    }

    public function reverse(Request $request, int $id): RedirectResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $reversal = $this->guard(fn () => $this->commands->dispatch(new ReverseEntry($request->user()->id, $id, $v['reason'])));

        return redirect()->route('admin.finance.entries.show', $reversal)->with('status', 'Écriture contre-passée.');
    }

    public function closePeriod(Request $request): RedirectResponse
    {
        $v = $request->validate(['year' => ['required', 'integer', 'between:2000,2100'], 'month' => ['nullable', 'integer', 'between:1,12']]);
        $this->guard(fn () => $this->commands->dispatch(new ClosePeriod($request->user()->id, (int) $v['year'], isset($v['month']) ? (int) $v['month'] : null)));

        return redirect()->route('admin.finance.index', 'periods')->with('status', 'Période clôturée.');
    }

    public function importStatement(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'source' => ['required', Rule::in(array_keys((array) config('accounting.statement_sources')))],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);
        $result = $this->guard(fn () => $this->commands->dispatch(new ImportStatement(
            $request->user()->id, $v['source'], (string) file_get_contents($request->file('file')->getRealPath()),
        )), 'file');

        return redirect()->route('admin.finance.index', 'statement-lines')
            ->with('status', "{$result['imported']} ligne(s) importée(s), {$result['skipped']} ignorée(s), {$result['matched']} rapprochée(s).");
    }

    public function reconcile(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'source' => ['required', Rule::in(array_keys((array) config('accounting.statement_sources')))],
            'statement_line_id' => ['nullable', 'integer', 'required_with:ledger_line_id'],
            'ledger_line_id' => ['nullable', 'integer', 'required_with:statement_line_id'],
        ]);
        $matched = $this->guard(fn () => $this->commands->dispatch(new ReconcileStatement(
            $request->user()->id, $v['source'], $v['statement_line_id'] ?? null, $v['ledger_line_id'] ?? null,
        )), 'ledger_line_id');

        return redirect()->route('admin.finance.index', 'statement-lines')->with('status', "{$matched} ligne(s) rapprochée(s).");
    }

    public function setBudget(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'label' => ['required', 'string', 'max:255'],
            'amount_minor' => ['required', 'integer', 'min:0'],
            'account_code' => ['nullable', 'regex:/^\d{1,20}$/', 'required_without:project_id'],
            'project_id' => ['nullable', 'integer', 'min:1', 'required_without:account_code'],
        ]);
        $this->guard(fn () => $this->commands->dispatch(new SetBudget(
            $request->user()->id, (int) $v['year'], $v['label'], (int) $v['amount_minor'], $v['account_code'] ?? null,
            isset($v['project_id']) ? (int) $v['project_id'] : null,
        )));

        return redirect()->route('admin.finance.index', 'budgets')->with('status', 'Budget enregistré.');
    }

    public function saveAccount(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'code' => ['required', 'regex:/^[1-9]\d{0,19}$/'],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $this->guard(fn () => $this->commands->dispatch(new SaveAccount($request->user()->id, $v['code'], $v['name'], (bool) ($v['is_active'] ?? true))), 'code');

        return redirect()->route('admin.finance.index', 'accounts')->with('status', 'Compte enregistré.');
    }

    public function report(Request $request, string $report): View|Response
    {
        $v = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'account' => ['nullable', 'string', 'max:20'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'format' => ['nullable', Rule::in(['html', 'csv', 'print'])],
        ]);

        $data = $this->guard(fn () => $this->queries->ask(new GetFinanceReport($request->user()->id, $report, $v)), 'account');

        return ($v['format'] ?? 'html') === 'csv'
            ? CsvResponse::report($data)
            : view((($v['format'] ?? 'html') === 'print') ? 'admin.finance.report-print' : 'admin.finance.report', ['report' => $data, 'reports' => LedgerReports::REPORTS, 'input' => $v]);
    }

    public function sageExport(Request $request, SageExport $export): Response
    {
        $v = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        FinanceGate::authorize($request->user()->id);

        return CsvResponse::stream($export->rows($v['from'], $v['to']), "sage_{$v['from']}_{$v['to']}.csv", ';');
    }

    public function showDocument(Request $request, int $id): View|Response
    {
        FinanceGate::authorize($request->user()->id);
        $document = DB::table('ledger_documents')->where('id', $id)->first() ?? abort(404);
        $html = view('admin.finance.document', ['document' => $document])->render();

        // Optional PDF: only when dompdf is installed (agent 6 adds it).
        if ($request->query('format') === 'pdf' && class_exists(Dompdf::class)) {
            $pdf = new Dompdf;
            $pdf->loadHtml($html);
            $pdf->render();

            return response((string) $pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$document->number.'.pdf"',
            ]);
        }

        return response($html);
    }

    /** Business-rule failures become field errors on the form (the API renders them as problem+json). */
    private function guard(callable $work, string $field = 'lines'): mixed
    {
        try {
            return $work();
        } catch (RuleViolation $violation) {
            if ($violation->status() === 404) {
                abort(404);
            }
            if ($violation->status() === 403) {
                abort(403);
            }

            throw ValidationException::withMessages([$violation->field() ?? $field => $violation->getMessage()]);
        }
    }
}
