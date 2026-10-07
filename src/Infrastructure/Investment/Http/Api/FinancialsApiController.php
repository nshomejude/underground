<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Http\Api;

use Application\Investment\Commands\DeleteFinancialReport;
use Application\Investment\Commands\SaveFinancialReport;
use Application\Investment\Commands\SubmitFinancialReport;
use Application\Investment\Queries\CompanyGrowth;
use Application\Investment\Queries\CompanyGrowthHandler;
use Application\Investment\Queries\ListMyFinancials;
use Application\Investment\Support\FinancialInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** /api/v1/companies/me/financials and /api/v1/analytics/company-growth. */
final class FinancialsApiController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $result = $this->queries->ask(new ListMyFinancials($request->user()->id));

        return response()->json(['data' => $result['reports'], 'meta' => ['trend' => $result['trend']]]);
    }

    public function show(Request $request, int $year): JsonResponse
    {
        $result = $this->queries->ask(new ListMyFinancials($request->user()->id, $year));

        return response()->json(['data' => $result['reports'][0]]);
    }

    public function save(Request $request, int $year): JsonResponse
    {
        $input = $request->validate(FinancialInput::rules() + ['attachment' => ['sometimes', 'file', 'max:'.(int) config('companies.documents_max_kb', 10240)]]);
        $file = $request->file('attachment');

        $this->commands->dispatch(new SaveFinancialReport(
            $request->user()->id, $year, FinancialInput::columns($input),
            $file?->getRealPath() ?: null, $file?->getClientOriginalName(),
        ));

        return $this->show($request, $year);
    }

    public function destroy(Request $request, int $year): JsonResponse
    {
        $this->commands->dispatch(new DeleteFinancialReport($request->user()->id, $year));

        return response()->json(null, 204);
    }

    public function submit(Request $request, int $year): JsonResponse
    {
        $this->commands->dispatch(new SubmitFinancialReport($request->user()->id, $year));

        return $this->show($request, $year);
    }

    public function growth(Request $request): JsonResponse
    {
        $input = $request->validate([
            'group_by' => ['sometimes', Rule::in(CompanyGrowthHandler::GROUPS)],
            'year' => ['sometimes', 'integer', 'min:1990', 'max:2100'],
            'suppress' => ['sometimes', 'boolean'],
        ]);

        return response()->json($this->queries->ask(new CompanyGrowth(
            $request->user()->id,
            $input['group_by'] ?? 'sector',
            isset($input['year']) ? (int) $input['year'] : null,
            filter_var($input['suppress'] ?? true, FILTER_VALIDATE_BOOL),
        )));
    }
}
