<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\Connection;
use App\Models\User;
use Application\Network\Support\DirectoryReadModel;
use Illuminate\Database\Eloquent\Builder;

final class ListMyConnectionsHandler
{
    public function __construct(private readonly DirectoryReadModel $directory) {}

    public function __invoke(ListMyConnections $query): ConnectionsHub
    {
        $user = User::query()->findOrFail($query->viewerId);

        /** @var array<string, Builder<Connection>> $lists */
        $lists = [
            'connections' => Connection::query()->involving($user->id)->where('status', 'accepted')->latest('responded_at'),
            'received' => Connection::query()->where('addressee_id', $user->id)->where('status', 'pending')->latest(),
            'sent' => Connection::query()->where('requester_id', $user->id)->whereIn('status', ['pending', 'declined'])->latest(),
            'blocked' => Connection::query()->where('blocked_by', $user->id)->where('status', 'blocked')->latest(),
        ];
        $tab = array_key_exists($query->tab, $lists) ? $query->tab : 'connections';

        $counts = array_map(fn (Builder $list): int => (clone $list)->reorder()->count(), $lists);

        $rows = $lists[$tab]
            ->with(['requester.profile', 'addressee.profile', 'conversation'])
            ->paginate($query->perPage, ['*'], 'page', max(1, $query->page));

        $others = collect($rows->items())->map(fn (Connection $c) => $c->otherParty($user))->unique('id');

        return new ConnectionsHub(
            tab: $tab,
            rows: $rows,
            counts: $counts,
            viewer: $user,
            tiers: $this->directory->tierSlugs($others),
            tierNames: $this->directory->tierNames(),
        );
    }
}
