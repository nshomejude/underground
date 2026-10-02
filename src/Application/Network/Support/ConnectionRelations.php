<?php

declare(strict_types=1);

namespace Application\Network\Support;

use App\Models\Connection;
use DateTimeImmutable;
use Domain\Network\Connections\ConnectionPolicy;

/** The relationship between two members, from the viewer's side (read model). */
final class ConnectionRelations
{
    /**
     * @return array{state: 'none'|'sent'|'received'|'connected'|'blocked'|'blocked_by_them'|'cooldown', connection: ?Connection}
     */
    public function between(int $viewerId, int $otherId): array
    {
        $c = Connection::query()->between($viewerId, $otherId)->first();

        if ($c === null) {
            return ['state' => 'none', 'connection' => null];
        }

        $state = match ($c->status) {
            'accepted' => 'connected',
            'pending' => $c->requester_id === $viewerId ? 'sent' : 'received',
            'blocked' => $c->blocked_by === $viewerId ? 'blocked' : 'blocked_by_them',
            'declined' => $this->cooldownActive($c, $viewerId) ? 'cooldown' : 'none',
            default => 'none',
        };

        return ['state' => $state, 'connection' => $c];
    }

    private function cooldownActive(Connection $declined, int $requesterId): bool
    {
        return $declined->requester_id === $requesterId
            && $declined->responded_at !== null
            && $declined->responded_at->gt(now()->subDays(ConnectionPolicy::COOLDOWN_DAYS));
    }
}
