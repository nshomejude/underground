<?php

declare(strict_types=1);

namespace Application\Network\Commands;

use Domain\Network\Repositories\ConnectionRepository;
use Domain\Shared\Exceptions\RuleViolation;

final class RemoveConnectionHandler
{
    public function __construct(private readonly ConnectionRepository $connections) {}

    public function __invoke(RemoveConnection $command): void
    {
        $connection = $this->connections->find($command->connectionId)
            ?? throw RuleViolation::notFound('Connection not found.');

        $connection->assertCanBeRemovedBy($command->actorId);
        $this->connections->delete($connection);
    }
}
