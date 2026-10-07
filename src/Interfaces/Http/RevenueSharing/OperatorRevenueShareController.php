<?php

declare(strict_types=1);

namespace Interfaces\Http\RevenueSharing;

use Application\RevenueSharing\Queries\GetBeneficiaryStatement;
use Application\RevenueSharing\Queries\GetRevenueShareSummary;
use Application\RevenueSharing\Queries\GetSettlementProof;
use Application\RevenueSharing\Queries\ListSettlements;
use Application\RevenueSharing\Queries\Period;
use Application\RevenueSharing\Services\RevenueShareAccess;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\Response;

/** /operator/revenue-share: read-only view for the operator (Opesware): aggregates and its own statement. */
final class OperatorRevenueShareController extends Controller
{
    public function __construct(private readonly QueryBus $queries) {}

    public function index(Request $request): View
    {
        [$from, $to] = $this->period($request);
        $id = $request->user()->id;

        return view('operator.revenue-share', [
            'from' => $from, 'to' => $to,
            'summary' => $this->queries->ask(new GetRevenueShareSummary($id, $from, $to)),
            'settlements' => $this->queries->ask(new ListSettlements($id, [], null, 50)),
        ]);
    }

    public function statement(Request $request): View
    {
        [$from, $to] = $this->period($request);
        $code = (string) DB::table('revenue_beneficiaries')->where('id', RevenueShareAccess::operatorBeneficiary($request->user()->id))->value('code');

        return view('admin.revenue-share.statement', [
            'statement' => $this->queries->ask(new GetBeneficiaryStatement($request->user()->id, $code, $from, $to)),
            'back' => route('operator.revenue-share.index', ['from' => $from, 'to' => $to]),
        ]);
    }

    public function proof(Request $request, int $id, ProofStorage $proofs): Response
    {
        try {
            $proof = $this->queries->ask(new GetSettlementProof($request->user()->id, $id));
        } catch (RuleViolation) {
            abort(404);
        }
        abort_unless($proofs->disk()->exists($proof['path']), 404);

        return $proofs->disk()->download($proof['path'], $proof['name']);
    }

    /** @return array{string, string} */
    private function period(Request $request): array
    {
        $v = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        try {
            return Period::of($v['from'] ?? null, $v['to'] ?? null);
        } catch (RuleViolation $e) {
            throw ValidationException::withMessages([$e->field() ?? 'from' => $e->getMessage()]);
        }
    }
}
