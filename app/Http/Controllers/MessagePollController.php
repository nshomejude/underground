<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Conversation;
use Application\Messaging\Commands\MarkConversationRead;
use Application\Messaging\Queries\PollConversation;
use Application\Messaging\ViewModels\MessageView;
use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

final class MessagePollController extends Controller
{
    public function __invoke(Request $request, Conversation $conversation, CommandBus $commands, QueryBus $queries): JsonResponse
    {
        $user = $request->user();

        try {
            $commands->dispatch(new MarkConversationRead($conversation->id, $user->id));
            $poll = $queries->ask(new PollConversation($conversation->id, $user->id, max(0, (int) $request->query('after', 0))));
        } catch (MessagingRuleViolation $e) {
            abort($e->status(), $e->getMessage());
        }

        return response()->json([
            'messages' => collect($poll->messages)->map(fn (MessageView $m) => $m->toWeb())->values(),
            'seen_id' => $poll->seenId,
            'unread' => $poll->unread,
        ])->header('Cache-Control', 'no-store');
    }
}
