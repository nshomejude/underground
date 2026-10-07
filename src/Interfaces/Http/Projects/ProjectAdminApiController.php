<?php

declare(strict_types=1);

namespace Interfaces\Http\Projects;

use Application\Projects\Commands\ChangeProjectStatus;
use Application\Projects\Commands\DefineProjectKpi;
use Application\Projects\Commands\PublishProjectUpdate;
use Application\Projects\Commands\RecordBeneficiaries;
use Application\Projects\Commands\RecordKpiReading;
use Application\Projects\Commands\RecordProjectExpense;
use Application\Projects\Commands\UpdateProjectFunding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Shared\Bus\CommandBus;

/** Admin writes (scope projects:write). The handlers enforce admin / finance rights. */
final class ProjectAdminApiController extends Controller
{
    public function __construct(private readonly CommandBus $commands) {}

    public function funding(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(AdminRules::funding());
        $this->commands->dispatch(new UpdateProjectFunding(
            $request->user()->id, $id, isset($d['funding_goal_minor']) ? (int) $d['funding_goal_minor'] : null,
            $d['currency'] ?? (string) config('projects.currency', 'XAF'), $d['start_date'] ?? null, $d['end_date'] ?? null,
            $d['region'] ?? null, $d['summary'] ?? null, (bool) ($d['is_public'] ?? false),
        ));

        return response()->json(['data' => ['id' => $id]]);
    }

    public function status(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(AdminRules::status());
        $this->commands->dispatch(new ChangeProjectStatus($request->user()->id, $id, $d['status']));

        return response()->json(['data' => ['id' => $id, 'status' => $d['status']]]);
    }

    public function publishUpdate(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(AdminRules::update());
        $updateId = $this->commands->dispatch(new PublishProjectUpdate(
            $request->user()->id, $id, $d['title'], $d['body'], AdminRules::storeAttachments($request),
        ));

        return response()->json(['data' => ['id' => $updateId]], 201);
    }

    public function recordExpense(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(AdminRules::expense());
        $expenseId = $this->commands->dispatch(new RecordProjectExpense(
            $request->user()->id, $id, (int) $d['amount_minor'], $d['category'], $d['supplier'] ?? null,
            $d['description'], $d['spent_on'], AdminRules::storeReceipt($request),
        ));

        return response()->json(['data' => ['id' => $expenseId]], 201);
    }

    public function defineKpi(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(AdminRules::kpi());
        $kpiId = $this->commands->dispatch(new DefineProjectKpi(
            $request->user()->id, $id, $d['name'], $d['unit'] ?? '', (float) ($d['baseline'] ?? 0), (float) $d['target'],
        ));

        return response()->json(['data' => ['id' => $kpiId]], 201);
    }

    public function kpiReading(Request $request, int $id, int $kpi): JsonResponse
    {
        $d = $request->validate(AdminRules::reading());
        $this->commands->dispatch(new RecordKpiReading($request->user()->id, $kpi, (float) $d['value'], $d['as_of']));

        return response()->json(['data' => ['kpi_id' => $kpi]], 201);
    }

    public function beneficiaries(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(AdminRules::beneficiaries());
        $this->commands->dispatch(new RecordBeneficiaries(
            $request->user()->id, $id, $d['category'], $d['label'] ?? '', (int) $d['planned'], (int) $d['actual'],
        ));

        return response()->json(['data' => ['id' => $id]]);
    }
}
