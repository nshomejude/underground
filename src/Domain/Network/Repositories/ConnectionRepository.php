<?php

declare(strict_types=1);

namespace Domain\Network\Repositories;

use Domain\Network\Connections\Connection;

interface ConnectionRepository
{
    public function find(int $id): ?Connection;

    /** The row between two members, whichever direction it runs. */
    public function between(int $a, int $b): ?Connection;

    public function pendingOutgoingCount(int $userId): int;

    /** Persists the aggregate (assigning its id when new). */
    public function save(Connection $connection): void;

    public function delete(Connection $connection): void;
}
