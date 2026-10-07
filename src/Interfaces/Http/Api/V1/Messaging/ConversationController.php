<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Messaging;

use App\Http\Controllers\Controller;
use Application\Messaging\Commands\MarkConversationRead;
use Application\Messaging\Queries\ListConversations;
use Application\Messaging\ViewModels\ConversationListItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** GET /conversations, POST /conversations/{id}/read. Rules live in the handlers. */
final class ConversationController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $viewerId = $request->user()->id;
        $page = $this->queries->ask(new ListConversations($viewerId, max(1, $request->integer('page', 1))));

        return response()->json([
            'data' => array_map(fn (ConversationListItem $c) => $c->toApi($viewerId), $page->items()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function read(Request $request, string $conversation): JsonResponse
    {
        $changed = $this->commands->dispatch(new MarkConversationRead((int) $conversation, $request->user()->id));

        return response()->json(['data' => ['conversation_id' => (int) $conversation, 'marked_read' => $changed]]);
    }
}
