<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\Connection;
use Domain\Shared\Exceptions\RuleViolation;

final class AdminGetConnectionHandler
{
    public function __invoke(AdminGetConnection $query): Connection
    {
        return Connection::query()
            ->with(['requester.profile', 'addressee.profile', 'conversation'])
            ->find($query->connectionId) ?? throw RuleViolation::notFound('Connection not found.');
    }
}
