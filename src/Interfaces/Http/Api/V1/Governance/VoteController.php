<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Governance;

use App\Http\Controllers\Controller;
use Application\Governance\Commands\CastVote;
use Application\Governance\Queries\GetMotion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/**
 * POST /motions/{id}/votes. One ballot per member per motion; a changed ballot is allowed only when the
 * motion allows it. The response returns only the caller's own ballot, never anyone else's.
 */
final class VoteController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function store(Request $request, string $motion): JsonResponse
    {
        $data = $request->validate([
            'choice' => ['required', 'string', 'max:80'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $userId = $request->user()->id;
        $voteId = $this->commands->dispatch(new CastVote((int) $motion, $userId, $data['choice'], $data['comment'] ?? null));

        $detail = $this->queries->ask(new GetMotion((int) $motion, $userId));

        return response()->json(['data' => [
            'id' => $voteId,
            'motion_id' => (int) $motion,
            'choice' => $detail->myVote?->choice,
            'comment' => $detail->myVote?->comment,
        ]], 201);
    }
}
