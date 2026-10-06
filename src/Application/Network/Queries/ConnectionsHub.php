<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\Connection;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ConnectionsHub
{
    /**
     * @param  LengthAwarePaginator<int, Connection>  $rows  one page of the selected tab's list
     * @param  array{connections: int, received: int, sent: int, blocked: int}  $counts
     * @param  array<int, string>  $tiers
     * @param  array<string, string>  $tierNames
     */
    public function __construct(
        public string $tab,
        public LengthAwarePaginator $rows,
        public array $counts,
        public User $viewer,
        public array $tiers,
        public array $tierNames,
    ) {}
}
