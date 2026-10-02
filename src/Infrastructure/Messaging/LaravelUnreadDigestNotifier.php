<?php

declare(strict_types=1);

namespace Infrastructure\Messaging;

use App\Models\User;
use App\Notifications\NewMessageNotification;
use Application\Messaging\ViewModels\DisplayName;
use Domain\Messaging\Services\UnreadDigestNotifier;
use Domain\Messaging\ValueObjects\UnreadGroup;

final class LaravelUnreadDigestNotifier implements UnreadDigestNotifier
{
    public function notify(UnreadGroup $group): void
    {
        $sender = User::query()->with('profile')->findOrFail($group->senderId);
        $recipient = User::query()->findOrFail($group->recipientId);

        $recipient->notify(new NewMessageNotification(
            DisplayName::of($sender),
            route('messages.show', $group->conversationId),
        ));
    }
}
