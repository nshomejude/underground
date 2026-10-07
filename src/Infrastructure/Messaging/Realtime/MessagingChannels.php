<?php

declare(strict_types=1);

namespace Infrastructure\Messaging\Realtime;

use App\Models\User;
use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Domain\Messaging\Policies\MessagingPolicy;
use Domain\Messaging\Repositories\ConversationRepository;
use Illuminate\Support\Facades\Broadcast;

/**
 * Private channel authorization. `conversation.{id}` follows MessagingPolicy::assertCanAccess
 * (parties of an accepted connection only, so blocked or withdrawn members are refused);
 * `user.{id}` is the member's own notification channel.
 */
final class MessagingChannels
{
    public static function register(): void
    {
        Broadcast::channel('conversation.{conversationId}', fn (User $user, string $conversationId): bool => self::conversation($user, $conversationId));
        Broadcast::channel('user.{userId}', fn (User $user, string $userId): bool => self::user($user, $userId));
    }

    public static function conversation(User $user, int|string $conversationId): bool
    {
        $ref = app(ConversationRepository::class)->find((int) $conversationId);

        if ($ref === null) {
            return false;
        }

        try {
            app(MessagingPolicy::class)->assertCanAccess($ref, (int) $user->id);
        } catch (MessagingRuleViolation) {
            return false;
        }

        return true;
    }

    public static function user(User $user, int|string $userId): bool
    {
        return (int) $user->id === (int) $userId;
    }
}
