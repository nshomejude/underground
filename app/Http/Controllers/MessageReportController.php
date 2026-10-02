<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MessageReportRequest;
use App\Models\Conversation;
use App\Models\Message;
use Application\Messaging\Commands\ReportMessage;
use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Shared\Bus\CommandBus;

final class MessageReportController extends Controller
{
    public function __invoke(
        MessageReportRequest $request,
        Conversation $conversation,
        Message $message,
        CommandBus $commands,
    ): JsonResponse|RedirectResponse {
        try {
            $commands->dispatch(new ReportMessage($conversation->id, $message->id, $request->user()->id, $request->validated('reason')));
        } catch (MessagingRuleViolation $e) {
            abort($e->status(), $e->getMessage());
        }

        $notice = 'Thank you. Your report has been sent to our team for review.';

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $notice]);
        }

        return redirect()->route('messages.show', $conversation)->with('messaging_status', $notice);
    }
}
