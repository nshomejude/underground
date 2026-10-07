<?php

declare(strict_types=1);

namespace Infrastructure\Messaging\Realtime;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Base for Messaging websocket events. Queued on `broadcast` and released only after the
 * surrounding transaction commits, so a rolled-back write never reaches a socket.
 */
abstract class MessageBroadcast implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public bool $afterCommit = true;

    public string $queue = 'broadcast';

    public static function conversationChannel(int $conversationId): PrivateChannel
    {
        return new PrivateChannel('conversation.'.$conversationId);
    }

    public static function userChannel(int $userId): PrivateChannel
    {
        return new PrivateChannel('user.'.$userId);
    }
}
