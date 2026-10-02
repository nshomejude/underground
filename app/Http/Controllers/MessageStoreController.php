<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MessageStoreRequest;
use App\Models\Conversation;
use Application\Messaging\Commands\SendMessage;
use Application\Messaging\Queries\GetMessage;
use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

final class MessageStoreController extends Controller
{
    public function __invoke(
        MessageStoreRequest $request,
        Conversation $conversation,
        CommandBus $commands,
        QueryBus $queries,
    ): JsonResponse|RedirectResponse {
        $user = $request->user();

        try {
            $messageId = $commands->dispatch(new SendMessage($conversation->id, $user->id, $request->validated('body')));
        } catch (MessagingRuleViolation $e) {
            if ($e->status() === 422) {
                throw ValidationException::withMessages(['body' => $e->getMessage()]);
            }

            abort($e->status(), $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $queries->ask(new GetMessage($messageId, $user->id))->toWeb()], 201);
        }

        return redirect()->to(route('messages.show', $conversation).'#composer');
    }
}
