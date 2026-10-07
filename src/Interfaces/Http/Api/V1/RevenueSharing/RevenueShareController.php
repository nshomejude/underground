<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\RevenueSharing;

use Application\RevenueSharing\Commands\RecordSettlement;
use Application\RevenueSharing\Queries\GetBeneficiaryStatement;
use Application\RevenueSharing\Queries\GetRevenueShareSummary;
use Application\RevenueSharing\Queries\ListAllocations;
use Application\RevenueSharing\Queries\ListSettlements;
use Application\RevenueSharing\Queries\ListSplitRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Interfaces\Http\RevenueSharing\ProofStorage;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** /api/v1/revenue-share/*: finance staff (all) and operator users (aggregates, own statement and settlements). */
final class RevenueShareController extends Controller
{
    public function __construct(private readonly CommandBus $commands, private readonly QueryBus $queries) {}

    public function summary(Request $request): JsonResponse
    {
        $v = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->queries->ask(new GetRevenueShareSummary($request->user()->id, $v['from'] ?? '', $v['to'] ?? ''))]);
    }

    public function allocations(Request $request): JsonResponse
    {
        $v = $request->validate([
            'cursor' => ['nullable', 'string', 'max:200'], 'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'purpose' => ['nullable', 'string', 'max:60'], 'channel' => ['nullable', Rule::in(['mtn', 'orange', 'manual'])],
            'beneficiary' => ['nullable', 'string', 'max:40'], 'intent_id' => ['nullable', 'string', 'max:64'],
            'kind' => ['nullable', Rule::in(['allocation', 'reversal'])], 'unmapped' => ['nullable', 'boolean'],
        ]);

        return response()->json($this->queries->ask(new ListAllocations(
            $request->user()->id, $v, $v['cursor'] ?? null, isset($v['limit']) ? (int) $v['limit'] : null,
        )));
    }

    public function settlements(Request $request): JsonResponse
    {
        $v = $request->validate([
            'cursor' => ['nullable', 'string', 'max:200'], 'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'beneficiary' => ['nullable', 'string', 'max:40'],
        ]);

        return response()->json($this->queries->ask(new ListSettlements(
            $request->user()->id, $v, $v['cursor'] ?? null, isset($v['limit']) ? (int) $v['limit'] : null,
        )));
    }

    public function statement(Request $request, string $beneficiary): JsonResponse
    {
        $v = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->queries->ask(new GetBeneficiaryStatement($request->user()->id, $beneficiary, $v['from'] ?? null, $v['to'] ?? null))]);
    }

    public function rules(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new ListSplitRules($request->user()->id))]);
    }

    public function storeSettlement(Request $request, ProofStorage $proofs): JsonResponse
    {
        $v = $request->validate(SettlementInput::rules());
        [$path, $name] = $proofs->store($request->file('proof'));

        $id = $this->commands->dispatch(new RecordSettlement(
            $request->user()->id, $v['beneficiary'], (int) $v['amount_minor'], $v['settled_on'], $v['reference'], $v['method'],
            $path, $name, $v['notes'] ?? null,
        ));

        return response()->json(['data' => ['id' => $id]], 201);
    }
}
