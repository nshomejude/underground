<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\Connection;
use Illuminate\Pagination\LengthAwarePaginator;

final class AdminListConnectionsHandler
{
    /**
     * @return array{counts: array<string, int>, collaborations: int, last7: int, connections: LengthAwarePaginator, status: ?string}
     */
    public function __invoke(AdminListConnections $query): array
    {
        $status = in_array($query->status, ['pending', 'accepted', 'declined', 'blocked'], true) ? $query->status : null;

        $counts = Connection::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $connections = Connection::query()
            ->with(['requester', 'addressee'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest()->paginate(20, ['*'], 'page', $query->page)->withQueryString();

        return [
            'counts' => [
                'total' => (int) $counts->sum(),
                'pending' => (int) ($counts['pending'] ?? 0),
                'accepted' => (int) ($counts['accepted'] ?? 0),
                'declined' => (int) ($counts['declined'] ?? 0),
                'blocked' => (int) ($counts['blocked'] ?? 0),
            ],
            'collaborations' => Connection::query()->where('kind', 'collaborate')->count(),
            'last7' => Connection::query()->where('created_at', '>=', now()->subDays(7))->count(),
            'connections' => $connections,
            'status' => $status,
        ];
    }
}
