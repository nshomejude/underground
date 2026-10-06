<?php

declare(strict_types=1);

namespace Application\Network\Commands;

use Domain\Network\Connections\ConnectionTargets;
use Domain\Network\Repositories\ConnectionRepository;
use Shared\Outbox\Outbox;

final class UnblockMemberHandler
{
    public function __construct(
        private readonly ConnectionTargets $targets,
        private readonly ConnectionRepository $connections,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(UnblockMember $command): void
    {
        $target = $this->targets->resolve($command->blockerId, $command->targetSlug);
        $connection = $this->connections->between($command->blockerId, $target->userId);

        if ($connection !== null && $connection->isBlockedBy($command->blockerId)) {
            $connection->unblockBy($command->blockerId);
            $this->connections->delete($connection);
            $this->outbox->record(...$connection->releaseEvents());
        }
    }
}
