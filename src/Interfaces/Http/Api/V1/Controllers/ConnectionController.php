<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Controllers;

use App\Http\Controllers\Concerns\ReportsRuleViolations;
use App\Models\Connection;
use Application\Network\Commands\RemoveConnection;
use Application\Network\Commands\RequestConnection;
use Application\Network\Commands\RespondToConnection;
use Application\Network\Commands\WithdrawConnection;
use Application\Network\Queries\ListConnections;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Interfaces\Http\Api\V1\Network\Resources;
use Interfaces\Http\Api\V1\Requests\PageRequest;
use Interfaces\Http\Api\V1\Requests\RespondToConnectionRequest;
use Interfaces\Http\Api\V1\Requests\StoreConnectionRequest;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Connection and collaboration requests between members. */
final class ConnectionController extends Controller
{
    use ReportsRuleViolations;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(PageRequest $request): JsonResponse
    {
        $page = $this->queries->ask(new ListConnections(
            $request->user()->id,
            (string) ($request->validated('view') ?? 'accepted'),
            $request->cursorValue(),
            $request->limitValue(),
        ));

        return response()->json([
            'data' => $page['items']->map(fn (Connection $c) => Resources::connection($c, $page['viewer']))->all(),
            'meta' => ['next_cursor' => $page['next_cursor']],
        ]);
    }

    public function store(StoreConnectionRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $id = $this->commands->dispatch(new RequestConnection(
                fromUserId: $request->user()->id,
                toSlug: $data['member'],
                kind: $data['kind'],
                message: trim($data['message']),
                topic: isset($data['topic']) ? trim($data['topic']) : null,
                sectors: $data['sectors'] ?? [],
            ));
        } catch (RuleViolation $violation) {
            throw $this->asValidationError($violation);
        }

        return response()->json(['data' => ['id' => $id, 'status' => 'pending']], 201);
    }

    public function respond(RespondToConnectionRequest $request, int $id): JsonResponse
    {
        $accept = $request->validated('action') === 'accept';
        $this->commands->dispatch(new RespondToConnection($id, $request->user()->id, $accept));

        return response()->json(['data' => ['id' => $id, 'status' => $accept ? 'accepted' : 'declined']]);
    }

    /** Withdraws a pending request you sent, or removes an accepted connection. */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $connection = Connection::query()->find($id);
        $userId = $request->user()->id;

        if ($connection !== null && $connection->status === 'accepted') {
            $this->commands->dispatch(new RemoveConnection($id, $userId));
        } else {
            $this->commands->dispatch(new WithdrawConnection($id, $userId));
        }

        return response()->json(null, 204);
    }
}
