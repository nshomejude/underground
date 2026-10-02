<?php

declare(strict_types=1);

namespace Application\Network\Commands;

use Domain\Network\Repositories\ConnectionRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;

final class WithdrawConnectionHandler
{
    public function __construct(
        private readonly ConnectionRepository $connections,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(WithdrawConnection $command): void
    {
        $connection = $this->connections->find($command->connectionId)
            ?? throw RuleViolation::notFound('Connection not found.');

        $connection->withdraw($command->actorId);
        $this->connections->delete($connection);
        $this->outbox->record(...$connection->releaseEvents());
    }
}
