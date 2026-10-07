<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Conversation;
use Application\Messaging\Commands\MarkConversationRead;
use Application\Messaging\Queries\GetConversation;
use Application\Messaging\Queries\ListConversations;
use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

final class MessageController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        return view('messages.index', [
            'conversations' => $this->queries->ask(new ListConversations($request->user()->id, max(1, $request->integer('page', 1)))),
        ]);
    }

    public function show(Request $request, Conversation $conversation): View
    {
        $viewer = $request->user();

        try {
            $this->commands->dispatch(new MarkConversationRead($conversation->id, $viewer->id));
            $thread = $this->queries->ask(new GetConversation($conversation->id, $viewer->id));
        } catch (MessagingRuleViolation $e) {
            abort($e->status(), $e->getMessage());
        }

        return view('messages.show', $thread->toViewData());
    }
}
