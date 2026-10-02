<?php

declare(strict_types=1);

namespace Application\Network\Commands;

use Domain\Network\Connections\ConnectionTargets;
use Domain\Network\Repositories\ConnectionRepository;

final class UnblockMemberHandler
{
    public function __construct(
        private readonly ConnectionTargets $targets,
        private readonly ConnectionRepository $connections,
    ) {}

    public function __invoke(UnblockMember $command): void
    {
        $target = $this->targets->resolve($command->blockerId, $command->targetSlug);
        $connection = $this->connections->between($command->blockerId, $target->userId);

        if ($connection !== null && $connection->isBlockedBy($command->blockerId)) {
            $this->connections->delete($connection);
        }
    }
}
