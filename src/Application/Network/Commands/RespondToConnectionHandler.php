<?php

declare(strict_types=1);

namespace Application\Network\Commands;

use DateTimeImmutable;
use Domain\Network\Access\MemberStandingReader;
use Domain\Network\Policies\NetworkAccessPolicy;
use Domain\Network\Repositories\ConnectionRepository;
use Domain\Network\Services\ConversationOpener;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;

final class RespondToConnectionHandler
{
    public function __construct(
        private readonly ConnectionRepository $connections,
        private readonly MemberStandingReader $members,
        private readonly NetworkAccessPolicy $access,
        private readonly ConversationOpener $conversations,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(RespondToConnection $command): void
    {
        $connection = $this->connections->find($command->connectionId)
            ?? throw RuleViolation::notFound('Connection not found.');

        $actor = $this->members->standing($command->actorId) ?? throw RuleViolation::notFound('Member not found.');

        $connection->respond($command->actorId, $command->accept, $this->access->canConnect($actor), new DateTimeImmutable);
        $this->connections->save($connection);

        if ($command->accept) {
            $this->conversations->openFor((int) $connection->id());
        }

        $this->outbox->record(...$connection->releaseEvents());
    }
}
