<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\Connection;
use App\Models\User;
use Application\Network\Support\ViewerStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Shared\Api\CursorPaginator;

final class ListConnectionsHandler
{
    public function __construct(private readonly ViewerStatus $viewers) {}

    /** @return array{data: list<Connection>, meta: array{limit: int, has_more: bool, next_cursor: ?string}, viewer: User} */
    public function __invoke(ListConnections $query): array
    {
        $this->viewers->requireNetworkAccess($query->viewerId);
        $viewer = User::query()->findOrFail($query->viewerId);

        /** @var Builder<Connection> $builder */
        $builder = Connection::query()->with(['requester.profile', 'addressee.profile', 'conversation']);

        match ($query->view) {
            'received' => $builder->where('addressee_id', $viewer->id)->where('status', 'pending'),
            'sent' => $builder->where('requester_id', $viewer->id)->whereIn('status', ['pending', 'declined']),
            'blocked' => $builder->where('blocked_by', $viewer->id)->where('status', 'blocked'),
            default => $builder->involving($viewer->id)->where('status', 'accepted'),
        };

        return CursorPaginator::paginate($builder, $query->cursor, $query->limit, descending: true) + ['viewer' => $viewer];
    }
}
