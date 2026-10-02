<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Governance;

use App\Http\Controllers\Controller;
use App\Models\Motion;
use Application\Governance\Commands\CancelMotion;
use Application\Governance\Commands\CloseDueMotions;
use Application\Governance\Commands\CloseMotionIfDue;
use Application\Governance\Commands\CreateMotion;
use Application\Governance\Commands\PublishMotion;
use Application\Governance\Commands\UpdateMotion;
use Application\Governance\Queries\GetMotion;
use Application\Governance\Queries\ListMotions;
use Application\Governance\ViewModels\MotionDetail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Interfaces\Http\Api\V1\Requests\MotionPayloadRequest;
use Interfaces\Http\Api\V1\Support\Paging;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Motions: list, read, create, edit, publish, cancel. Eligibility and ballot secrecy are enforced in the handlers. */
final class MotionController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['bucket' => ['nullable', Rule::in(['open', 'decided', 'mine'])]]);

        $this->commands->dispatch(new CloseDueMotions);

        $limit = Paging::limit($request);
        $page = $this->queries->ask(new ListMotions(
            viewerId: $request->user()->id,
            bucket: (string) ($request->query('bucket') ?: 'open'),
            limit: $limit,
            beforeId: Paging::cursor($request),
        ));

        $items = $page['motions']->map(fn (Motion $m) => MotionDetail::summary($m, $page['myVotes'][$m->id] ?? null))->all();

        return response()->json(Paging::envelope($items, $limit, $page['hasMore']));
    }

    public function show(Request $request, string $motion): JsonResponse
    {
        $this->commands->dispatch(new CloseMotionIfDue((int) $motion));

        return response()->json(['data' => $this->detail((int) $motion, $request->user()->id)]);
    }

    public function store(MotionPayloadRequest $request): JsonResponse
    {
        $id = $this->commands->dispatch(new CreateMotion($request->user()->id, $request->motionData(), $request->wantsToPublish()));

        return response()->json(['data' => $this->detail($id, $request->user()->id)], 201, ['Location' => url("/api/v1/motions/{$id}")]);
    }

    public function update(MotionPayloadRequest $request, string $motion): JsonResponse
    {
        $id = $this->commands->dispatch(new UpdateMotion((int) $motion, $request->user()->id, $request->motionData(), $request->wantsToPublish()));

        return response()->json(['data' => $this->detail($id, $request->user()->id)]);
    }

    public function publish(Request $request, string $motion): JsonResponse
    {
        $this->commands->dispatch(new PublishMotion((int) $motion, $request->user()->id));

        return response()->json(['data' => $this->detail((int) $motion, $request->user()->id)]);
    }

    public function cancel(Request $request, string $motion): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);

        $this->commands->dispatch(new CancelMotion((int) $motion, $request->user()->id, $data['reason'] ?? null));

        return response()->json(['data' => $this->detail((int) $motion, $request->user()->id)]);
    }

    /** @return array<string, mixed> */
    private function detail(int $motionId, int $viewerId): array
    {
        return $this->queries->ask(new GetMotion($motionId, $viewerId))->toApi();
    }
}
