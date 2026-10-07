<?php

declare(strict_types=1);

namespace Interfaces\Http\Projects;

use Application\Projects\Commands\ContributeToProject;
use Application\Projects\Queries\GetProjectBeneficiaries;
use Application\Projects\Queries\GetProjectTransparency;
use Application\Projects\Queries\ListProjectContributions;
use Application\Projects\Queries\ListProjectExpenses;
use Application\Projects\Queries\ListProjectUpdates;
use Application\Projects\Queries\ListPublicProjects;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Public-tier project reads and the member contribution endpoint. */
final class ProjectApiController extends Controller
{
    public function __construct(private readonly CommandBus $commands, private readonly QueryBus $queries) {}

    public function index(Request $request): JsonResponse
    {
        [$cursor, $limit] = $this->page($request);

        return response()->json($this->queries->ask(new ListPublicProjects($cursor, $limit)));
    }

    public function show(string $project): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new GetProjectTransparency($project))]);
    }

    public function updates(Request $request, string $project): JsonResponse
    {
        [$cursor, $limit] = $this->page($request);

        return response()->json($this->queries->ask(new ListProjectUpdates($project, $cursor, $limit)));
    }

    public function contributions(Request $request, string $project): JsonResponse
    {
        [$cursor, $limit] = $this->page($request);

        return response()->json($this->queries->ask(new ListProjectContributions($project, $cursor, $limit)));
    }

    public function expenses(Request $request, string $project): JsonResponse
    {
        [$cursor, $limit] = $this->page($request);

        return response()->json($this->queries->ask(new ListProjectExpenses($project, $cursor, $limit)));
    }

    public function beneficiaries(string $project): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new GetProjectBeneficiaries($project))]);
    }

    public function contribute(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(ContributionRules::rules());

        $intentId = $this->commands->dispatch(new ContributeToProject(
            projectId: $id,
            payerUserId: $request->user()->id,
            amountMinor: (int) $data['amount_minor'],
            msisdn: $data['msisdn'],
            channel: $data['channel'] ?? null,
            displayName: $data['display_name'] ?? null,
            anonymous: (bool) ($data['anonymous'] ?? true),
            // Scoped per user so one client cannot squat another's key (L5).
            idempotencyKey: 'proj:'.$request->user()->id.':'.mb_substr((string) ($request->header('Idempotency-Key') ?: Str::uuid()), 0, 150),
        ));

        return response()->json(['data' => [
            'intent_id' => $intentId,
            'status' => 'pending',
            'payment_url' => url('/payments/'.$intentId),
        ]], 202);
    }

    /** @return array{0: ?string, 1: ?int} */
    private function page(Request $request): array
    {
        $v = $request->validate([
            'cursor' => ['nullable', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return [$v['cursor'] ?? null, isset($v['limit']) ? (int) $v['limit'] : null];
    }
}
