<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Messaging;

use App\Http\Controllers\Controller;
use Application\Messaging\Commands\ReportMessage;
use Application\Messaging\Commands\SendMessage;
use Application\Messaging\Queries\GetMessage;
use Application\Messaging\Queries\ListMessages;
use Application\Messaging\ViewModels\MessageView;
use Domain\Messaging\Policies\MessagingPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Interfaces\Http\Api\V1\Support\Paging;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Messages inside a conversation: list/poll, send, report. */
final class MessageController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    /**
     * `direction=older` (default): newest first, `cursor` continues further back.
     * `direction=newer`: oldest first after `cursor`: poll with `meta.latest_cursor`.
     */
    public function index(Request $request, string $conversation): JsonResponse
    {
        $request->validate(['direction' => ['nullable', Rule::in(['older', 'newer'])]]);

        $limit = Paging::limit($request);
        $cursor = Paging::cursor($request);
        $newer = $request->query('direction') === 'newer';

        $page = $this->queries->ask(new ListMessages(
            conversationId: (int) $conversation,
            viewerId: $request->user()->id,
            limit: $limit,
            beforeId: $newer ? null : $cursor,
            afterId: $newer ? ($cursor ?? 0) : null,
        ));

        $items = array_map(fn (MessageView $m) => $m->toApi(), $page['messages']);
        $latest = $items === [] ? null : max(array_column($items, 'id'));

        return response()->json(Paging::envelope($items, $limit, $page['hasMore'], $latest));
    }

    public function store(Request $request, string $conversation): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:'.MessagingPolicy::MAX_LENGTH]]);

        $userId = $request->user()->id;
        $messageId = $this->commands->dispatch(new SendMessage((int) $conversation, $userId, $data['body']));

        return response()->json(['data' => $this->queries->ask(new GetMessage($messageId, $userId))->toApi()], 201);
    }

    public function report(Request $request, string $conversation, string $message): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $this->commands->dispatch(new ReportMessage((int) $conversation, (int) $message, $request->user()->id, $data['reason'] ?? null));

        return response()->json(['data' => ['message_id' => (int) $message, 'reported' => true]], 202);
    }
}
