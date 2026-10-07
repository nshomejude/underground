<?php

declare(strict_types=1);

namespace Interfaces\Http\RevenueSharing;

use Application\RevenueSharing\Commands\RecordSettlement;
use Application\RevenueSharing\Commands\SetSplitRule;
use Application\RevenueSharing\Queries\GetBeneficiaryStatement;
use Application\RevenueSharing\Queries\GetRevenueShareSummary;
use Application\RevenueSharing\Queries\GetSettlementProof;
use Application\RevenueSharing\Queries\ListAllocations;
use Application\RevenueSharing\Queries\ListAllocationsHandler;
use Application\RevenueSharing\Queries\ListSettlements;
use Application\RevenueSharing\Queries\ListSplitRules;
use Application\RevenueSharing\Queries\Period;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Interfaces\Http\Accounting\CsvResponse;
use Interfaces\Http\Api\V1\RevenueSharing\SettlementInput;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\Response;

/** /admin/finance/revenue-share: what is owed to FECAPME and to Opesware. Finance staff only. */
final class RevenueShareAdminController extends Controller
{
    public function __construct(private readonly CommandBus $commands, private readonly QueryBus $queries) {}

    public function index(Request $request): View
    {
        $f = $this->filters($request);
        $id = $request->user()->id;

        return view('admin.revenue-share.index', [
            'filters' => $f,
            'summary' => $this->guard(fn () => $this->queries->ask(new GetRevenueShareSummary($id, $f['from'], $f['to'])), 'from'),
            'allocations' => $this->guard(fn () => $this->queries->ask(new ListAllocations($id, $f, $request->query('cursor') ? (string) $request->query('cursor') : null, 50)), 'cursor'),
            'settlements' => $this->queries->ask(new ListSettlements($id, [], null, 20)),
            'methods' => array_keys((array) config('revenue_share.settlement_methods')),
            'purposes' => (array) config('revenue_share.purpose_labels'),
        ]);
    }

    public function exportAllocations(Request $request): Response
    {
        $f = $this->filters($request);
        $this->queries->ask(new ListAllocations($request->user()->id, $f, null, 1)); // authorizes

        $rows = (static function () use ($f): \Generator {
            yield ['id', 'date', 'kind', 'intent_id', 'purpose', 'channel', 'provider', 'beneficiary', 'rule_id', 'percent', 'gross_minor', 'amount_minor', 'currency', 'unmapped', 'ledger_entry_id'];
            foreach (ListAllocationsHandler::builder($f)->lazyById(500, 'id') as $a) {
                $r = ListAllocationsHandler::row($a);
                yield [$r['id'], $r['occurred_on'], $r['kind'], $r['intent_id'], $r['purpose'], $r['channel'], (string) $r['provider'], $r['beneficiary'],
                    (string) $r['rule_id'], $r['percent_bp'] / 100, $r['gross_minor'], $r['amount_minor'], $r['currency'], $r['unmapped'] ? 'yes' : 'no', (string) $r['ledger_entry_id']];
            }
        })();

        return CsvResponse::stream($rows, "revenue_share_allocations_{$f['from']}_{$f['to']}.csv");
    }

    public function rules(Request $request): View
    {
        return view('admin.revenue-share.rules', [
            'data' => $this->queries->ask(new ListSplitRules($request->user()->id)),
            'purposes' => (array) config('revenue_share.purpose_labels'),
        ]);
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'purpose' => ['required', 'string', 'max:60'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'shares' => ['required', 'array', 'min:1'],
            'shares.*' => ['required', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->guard(fn () => $this->commands->dispatch(new SetSplitRule(
            $request->user()->id, $v['purpose'], $v['effective_from'], $v['shares'], $v['reason'],
        )), 'shares');

        return redirect()->route('admin.finance.revenue-share.rules')->with('status', 'Règle de partage enregistrée.');
    }

    public function storeSettlement(Request $request, ProofStorage $proofs): RedirectResponse
    {
        $v = $request->validate(SettlementInput::rules());
        [$path, $name] = $proofs->store($request->file('proof'));

        $this->guard(fn () => $this->commands->dispatch(new RecordSettlement(
            $request->user()->id, $v['beneficiary'], (int) $v['amount_minor'], $v['settled_on'], $v['reference'], $v['method'],
            $path, $name, $v['notes'] ?? null,
        )), 'amount_minor');

        return redirect()->route('admin.finance.revenue-share.index')->with('status', 'Reversement enregistré.');
    }

    public function proof(Request $request, int $id, ProofStorage $proofs): Response
    {
        $proof = $this->guard(fn () => $this->queries->ask(new GetSettlementProof($request->user()->id, $id)));
        abort_unless($proofs->disk()->exists($proof['path']), 404);

        return $proofs->disk()->download($proof['path'], $proof['name']);
    }

    public function statement(Request $request, string $beneficiary): View
    {
        $f = $this->filters($request);

        return view('admin.revenue-share.statement', [
            'statement' => $this->guard(fn () => $this->queries->ask(new GetBeneficiaryStatement($request->user()->id, $beneficiary, $f['from'], $f['to'])), 'from'),
            'back' => route('admin.finance.revenue-share.index', ['from' => $f['from'], 'to' => $f['to']]),
        ]);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'purpose' => ['nullable', 'string', 'max:60'], 'channel' => ['nullable', Rule::in(['mtn', 'orange', 'manual'])],
            'beneficiary' => ['nullable', 'string', 'max:40'], 'intent_id' => ['nullable', 'string', 'max:64'],
            'kind' => ['nullable', Rule::in(['allocation', 'reversal'])], 'unmapped' => ['nullable', 'boolean'],
        ]);
        [$v['from'], $v['to']] = $this->guard(fn () => Period::of($v['from'] ?? null, $v['to'] ?? null), 'from');

        return $v;
    }

    private function guard(callable $work, string $field = 'from'): mixed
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
