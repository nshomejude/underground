<?php

declare(strict_types=1);

namespace Application\Messaging\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Ids of a member's conversations whose connection is still accepted (the only ones they may use). */
final class OpenConversationIds
{
    public static function forUser(int $userId): Builder
    {
        return DB::table('conversations')
            ->join('connections', 'connections.id', '=', 'conversations.connection_id')
            ->where('connections.status', 'accepted')
            ->where(fn ($q) => $q->where('connections.requester_id', $userId)->orWhere('connections.addressee_id', $userId))
            ->select('conversations.id');
    }
}
