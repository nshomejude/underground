<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Accounting;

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
use Application\Accounting\Services\SageExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Interfaces\Http\Accounting\CsvResponse;
use Interfaces\Http\Accounting\EntryInput;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\Response;

/** /api/v1/accounting/*: finance staff only (accounting:read / accounting:write keys). */
final class AccountingController extends Controller
{
    public function __construct(private readonly CommandBus $commands, private readonly QueryBus $queries) {}

    public function index(Request $request, string $resource): JsonResponse
    {
        $v = $request->validate([
            'cursor' => ['nullable', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'journal' => ['nullable', 'string', 'max:10'],
            'source_type' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'kind' => ['nullable', Rule::in(['invoice', 'receipt'])],
            'source' => ['nullable', Rule::in(array_keys((array) config('accounting.statement_sources')))],
            'unmatched' => ['nullable', 'boolean'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ]);

        return response()->json($this->queries->ask(new ListLedger(
            $request->user()->id, $resource, $v, $v['cursor'] ?? null, isset($v['limit']) ? (int) $v['limit'] : null,
        )));
    }

    public function showEntry(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new GetEntry($request->user()->id, $id))]);
    }

    public function report(Request $request, string $report): Response
    {
        $v = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'account' => ['nullable', 'string', 'max:20'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'format' => ['nullable', Rule::in(['json', 'csv'])],
        ]);

        $data = $this->queries->ask(new GetFinanceReport($request->user()->id, $report, $v));

        return ($v['format'] ?? 'json') === 'csv' ? CsvResponse::report($data) : response()->json(['data' => $data]);
    }

    public function sageExport(Request $request, SageExport $export): Response
    {
        $v = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $this->queries->ask(new GetFinanceReport($request->user()->id, 'cash-position', ['to' => $v['to']])); // authorizes

        return CsvResponse::stream($export->rows($v['from'], $v['to']), "sage_{$v['from']}_{$v['to']}.csv", ';');
    }

    public function storeEntry(Request $request): JsonResponse
    {
        $v = EntryInput::validate($request);
        $id = $this->commands->dispatch(new PostManualEntry(
            $request->user()->id, $v['journal'], $v['date'], $v['description'], $v['lines'], $v['currency'] ?? 'XAF', $v['reference'] ?? null,
        ));

        return response()->json(['data' => $this->queries->ask(new GetEntry($request->user()->id, (int) $id))], 201);
    }

    public function reverse(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $reversal = $this->commands->dispatch(new ReverseEntry($request->user()->id, $id, $v['reason']));

        return response()->json(['data' => $this->queries->ask(new GetEntry($request->user()->id, (int) $reversal))], 201);
    }

    public function closePeriod(Request $request): JsonResponse
    {
        $v = $request->validate(['year' => ['required', 'integer', 'between:2000,2100'], 'month' => ['nullable', 'integer', 'between:1,12']]);
        $closed = $this->commands->dispatch(new ClosePeriod($request->user()->id, (int) $v['year'], isset($v['month']) ? (int) $v['month'] : null));

        return response()->json(['data' => ['year' => (int) $v['year'], 'month' => $v['month'] ?? null, 'closed_periods' => $closed]]);
    }

    public function importStatement(Request $request): JsonResponse
    {
        $v = $request->validate([
            'source' => ['required', Rule::in(array_keys((array) config('accounting.statement_sources')))],
            'csv' => ['required_without:file', 'nullable', 'string', 'max:2000000'],
            'file' => ['required_without:csv', 'nullable', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);
        $csv = $request->hasFile('file') ? (string) file_get_contents($request->file('file')->getRealPath()) : (string) $v['csv'];

        return response()->json(['data' => $this->commands->dispatch(new ImportStatement($request->user()->id, $v['source'], $csv))], 201);
    }

    public function reconcile(Request $request): JsonResponse
    {
        $v = $request->validate([
            'source' => ['required', Rule::in(array_keys((array) config('accounting.statement_sources')))],
            'statement_line_id' => ['nullable', 'integer', 'required_with:ledger_line_id'],
            'ledger_line_id' => ['nullable', 'integer', 'required_with:statement_line_id'],
        ]);
        $matched = $this->commands->dispatch(new ReconcileStatement(
            $request->user()->id, $v['source'], $v['statement_line_id'] ?? null, $v['ledger_line_id'] ?? null,
        ));

        return response()->json(['data' => ['matched' => $matched]]);
    }

    public function setBudget(Request $request): JsonResponse
    {
        $v = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'label' => ['required', 'string', 'max:255'],
            'amount_minor' => ['required', 'integer', 'min:0'],
            'account_code' => ['nullable', 'regex:/^\d{1,20}$/', 'required_without:project_id'],
            'project_id' => ['nullable', 'integer', 'min:1', 'required_without:account_code'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);
        $id = $this->commands->dispatch(new SetBudget(
            $request->user()->id, (int) $v['year'], $v['label'], (int) $v['amount_minor'], $v['account_code'] ?? null,
            isset($v['project_id']) ? (int) $v['project_id'] : null, strtoupper($v['currency'] ?? 'XAF'),
        ));

        return response()->json(['data' => ['id' => $id]]);
    }

    public function saveAccount(Request $request): JsonResponse
    {
        $v = $request->validate([
            'code' => ['required', 'regex:/^[1-9]\d{0,19}$/'],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $id = $this->commands->dispatch(new SaveAccount($request->user()->id, $v['code'], $v['name'], (bool) ($v['is_active'] ?? true)));

        return response()->json(['data' => ['id' => $id, 'code' => $v['code']]]);
    }
}
