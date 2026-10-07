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
use Illuminate\Http\Response;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

final class MessagePollController extends Controller
{
    /**
     * Read-only unless the other party sent something new: only then are their
     * messages marked read. `?after=<lastMessageId>` keeps the query on the
     * index; `?seen=<seenId>` lets us answer 204 when nothing changed.
     */
    public function __invoke(Request $request, Conversation $conversation, CommandBus $commands, QueryBus $queries): JsonResponse|Response
    {
        $user = $request->user();

        try {
            $poll = $queries->ask(new PollConversation($conversation->id, $user->id, max(0, (int) $request->query('after', 0))));

            $unread = $poll->unread;
            if (collect($poll->messages)->contains(fn (MessageView $m) => ! $m->mine)) {
                $unread = max(0, $unread - (int) $commands->dispatch(new MarkConversationRead($conversation->id, $user->id)));
            }
        } catch (MessagingRuleViolation $e) {
            abort($e->status(), $e->getMessage());
        }

        if ($poll->messages === [] && $request->has('seen') && (int) $request->query('seen') === $poll->seenId) {
            return response()->noContent()->header('Cache-Control', 'no-store');
        }

        return response()->json([
            'messages' => collect($poll->messages)->map(fn (MessageView $m) => $m->toWeb())->values(),
            'seen_id' => $poll->seenId,
            'unread' => $unread,
        ])->header('Cache-Control', 'no-store');
    }
}
