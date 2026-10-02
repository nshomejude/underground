<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\Connection;
use App\Models\User;
use Illuminate\Support\Collection;

final readonly class ConnectionsHub
{
    /**
     * @param  Collection<int, Connection>  $accepted
     * @param  Collection<int, Connection>  $received
     * @param  Collection<int, Connection>  $sent
     * @param  Collection<int, Connection>  $blocked
     * @param  array<int, string>  $tiers
     * @param  array<string, string>  $tierNames
     */
    public function __construct(
        public Collection $accepted,
        public Collection $received,
        public Collection $sent,
        public Collection $blocked,
        public User $viewer,
        public array $tiers,
        public array $tierNames,
    ) {}
}
