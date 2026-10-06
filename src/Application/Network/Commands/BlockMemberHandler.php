<?php

declare(strict_types=1);

namespace Application\Network\Commands;

use DateTimeImmutable;
use Domain\Network\Connections\Connection;
use Domain\Network\Connections\ConnectionTargets;
use Domain\Network\Repositories\ConnectionRepository;
use Shared\Outbox\Outbox;

final class BlockMemberHandler
{
    public function __construct(
        private readonly ConnectionTargets $targets,
        private readonly ConnectionRepository $connections,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(BlockMember $command): void
    {
        $target = $this->targets->resolve($command->blockerId, $command->targetSlug);

        $connection = Connection::block(
            $command->blockerId,
            $target->userId,
            $this->connections->between($command->blockerId, $target->userId),
            new DateTimeImmutable,
        );

        $this->connections->save($connection);
        $this->outbox->record(...$connection->releaseEvents());
    }
}
