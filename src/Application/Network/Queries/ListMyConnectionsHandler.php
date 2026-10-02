<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\Connection;
use App\Models\User;
use Application\Network\Support\DirectoryReadModel;

final class ListMyConnectionsHandler
{
    public function __construct(private readonly DirectoryReadModel $directory) {}

    public function __invoke(ListMyConnections $query): ConnectionsHub
    {
        $user = User::query()->findOrFail($query->viewerId);
        $load = ['requester.profile', 'addressee.profile', 'conversation'];

        $accepted = Connection::query()->involving($user->id)->where('status', 'accepted')->with($load)->latest('responded_at')->get();
        $received = Connection::query()->where('addressee_id', $user->id)->where('status', 'pending')->with($load)->latest()->get();
        $sent = Connection::query()->where('requester_id', $user->id)->whereIn('status', ['pending', 'declined'])->with($load)->latest()->get();
        $blocked = Connection::query()->where('blocked_by', $user->id)->where('status', 'blocked')->with($load)->latest()->get();

        $others = $accepted->merge($received)->merge($sent)->merge($blocked)
            ->map(fn (Connection $c) => $c->otherParty($user))->unique('id');

        return new ConnectionsHub(
            accepted: $accepted,
            received: $received,
            sent: $sent,
            blocked: $blocked,
            viewer: $user,
            tiers: $this->directory->tierSlugs($others),
            tierNames: $this->directory->tierNames(),
        );
    }
}
