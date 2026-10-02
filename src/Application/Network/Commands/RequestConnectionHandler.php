<?php

declare(strict_types=1);

namespace Application\Network\Commands;

use DateTimeImmutable;
use Domain\Network\Access\MemberStandingReader;
use Domain\Network\Connections\Connection;
use Domain\Network\Connections\ConnectionPolicy;
use Domain\Network\Connections\ConnectionTargets;
use Domain\Network\Matching\MatchScorer;
use Domain\Network\Repositories\ConnectionRepository;
use Domain\Network\Repositories\ProfileRepository;
use Domain\Network\Services\ConnectionRequestLimiter;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;

final class RequestConnectionHandler
{
    public function __construct(
        private readonly MemberStandingReader $members,
        private readonly ConnectionTargets $targets,
        private readonly ConnectionRepository $connections,
        private readonly ProfileRepository $profiles,
        private readonly ConnectionPolicy $policy,
        private readonly ConnectionRequestLimiter $limiter,
        private readonly MatchScorer $scorer,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(RequestConnection $command): int
    {
        $from = $this->members->standing($command->fromUserId) ?? throw RuleViolation::notFound('Member not found.');
        $to = $this->targets->resolve($from->userId, $command->toSlug);
        $now = new DateTimeImmutable;

        $existing = $this->connections->between($from->userId, $to->userId);

        $this->policy->assertCanRequest(
            from: $from,
            to: $to,
            kind: $command->kind,
            blockedPair: $existing?->status() === Connection::BLOCKED,
            existing: $existing,
            pendingOutgoing: $this->connections->pendingOutgoingCount($from->userId),
            rateLimited: $this->limiter->tooMany($from->userId, ConnectionPolicy::REQUESTS_PER_HOUR),
            now: $now,
        );

        $mine = $this->profiles->findByUserId($from->userId);
        $theirs = $this->profiles->findByUserId($to->userId);
        $score = $mine !== null && $theirs !== null
            ? $this->scorer->score($mine->toMatchProfile(), $theirs->toMatchProfile(), $from->tierRank, $to->tierRank)['score']
            : null;

        $connection = Connection::request(
            $from->userId,
            $to->userId,
            $command->kind,
            $command->message,
            $command->topic,
            $command->sectors,
            $score,
            $existing,
        );

        $this->connections->save($connection);
        $this->limiter->hit($from->userId);
        $this->outbox->record(...$connection->releaseEvents());

        return (int) $connection->id();
    }
}
